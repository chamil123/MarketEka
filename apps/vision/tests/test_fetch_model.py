"""The model download: a short download is resumed, a wrong file is never kept. No network: a local server."""

import hashlib
import importlib.util
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

import pytest

path = Path(__file__).resolve().parent.parent / "scripts" / "fetch_model.py"
spec = importlib.util.spec_from_file_location("fetch_model", path)
fetch_model = importlib.util.module_from_spec(spec)
spec.loader.exec_module(fetch_model)

BODY = bytes(range(256)) * 400  # 102,400 bytes


class Server(BaseHTTPRequestHandler):
    """Sends the first half of the file and drops the connection; honours a Range for the rest."""

    requests: list[str | None] = []

    def do_GET(self):  # noqa: N802
        wanted = self.headers.get("Range")
        Server.requests.append(wanted)
        if wanted:
            start = int(wanted.removeprefix("bytes=").rstrip("-"))
            self.send_response(206)
            self.send_header("Content-Length", str(len(BODY) - start))
            self.end_headers()
            self.wfile.write(BODY[start:])
            return
        self.send_response(200)
        self.send_header("Content-Length", str(len(BODY)))
        self.end_headers()
        self.wfile.write(BODY[: len(BODY) // 2])
        self.close_connection = True

    def log_message(self, *args):
        pass


@pytest.fixture
def server(monkeypatch):
    Server.requests = []
    httpd = ThreadingHTTPServer(("127.0.0.1", 0), Server)
    threading.Thread(target=httpd.serve_forever, daemon=True).start()
    monkeypatch.setattr(fetch_model.time, "sleep", lambda seconds: None)
    yield f"http://127.0.0.1:{httpd.server_port}/file"
    httpd.shutdown()


def test_a_short_download_goes_on_from_where_it_stopped(server, tmp_path, monkeypatch):
    target = tmp_path / "model.onnx"
    original = fetch_model.download
    # Every request goes to the local server instead of Hugging Face.
    monkeypatch.setattr(fetch_model, "download", lambda url, part, size: original(server, part, size))

    fetch_model.fetch("file", target, hashlib.sha256(BODY).hexdigest(), len(BODY))

    assert target.read_bytes() == BODY
    assert Server.requests == [None, f"bytes={len(BODY) // 2}-"]
    assert not target.with_suffix(".onnx.part").exists()


def test_a_whole_file_with_the_wrong_sha256_is_not_kept(server, tmp_path, monkeypatch):
    target = tmp_path / "model.onnx"
    original = fetch_model.download
    monkeypatch.setattr(fetch_model, "download", lambda url, part, size: original(server, part, size))

    with pytest.raises(SystemExit, match="sha256 is"):
        fetch_model.fetch("file", target, "0" * 64, len(BODY))

    assert not target.exists()
    assert not target.with_suffix(".onnx.part").exists()


def test_a_file_already_there_and_right_is_not_downloaded_again(server, tmp_path, monkeypatch):
    target = tmp_path / "model.onnx"
    target.write_bytes(BODY)
    monkeypatch.setattr(fetch_model, "download", lambda *args: pytest.fail("downloaded again"))

    fetch_model.fetch("file", target, hashlib.sha256(BODY).hexdigest(), len(BODY))
