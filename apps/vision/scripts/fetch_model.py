"""Download the model files into apps/vision/models/ and check each one's sha256.

    python scripts/fetch_model.py [--dir models]

The files are SigLIP base (patch 16, 224 px) in ONNX form, 8-bit, from the Xenova/siglip-base-patch16-224
repository on Hugging Face, pinned to one revision: a changed file fails the check instead of being used.
A file that is already there with the right sha256 is not downloaded again. Standard library only, so the
Docker build can run it before anything is installed.
"""

from __future__ import annotations

import argparse
import hashlib
import sys
import time
import urllib.request
from pathlib import Path

REPOSITORY = "Xenova/siglip-base-patch16-224"
REVISION = "4649052661e53c7000355844105f8a1792088239"

# A slow link can drop a download part way; each new attempt goes on from where the last one stopped.
ATTEMPTS = 6

# (path in the repository, name on disk, sha256, size in bytes)
FILES = [
    (
        "onnx/vision_model_quantized.onnx",
        "vision_model_quantized.onnx",
        "ef14a954f3d57e1806666432bd9785004c1dc27100aa260eee0cb0f10a5de058",
        99_499_129,
    ),
    (
        "onnx/text_model_quantized.onnx",
        "text_model_quantized.onnx",
        "ad0329b1f35acc66d8953ff2559ce358da8eb0a7011794cf951523d63a4dbce2",
        111_475_220,
    ),
    (
        "tokenizer.json",
        "tokenizer.json",
        "4a17c975210be5ab4c36b47d8dae4eefb866dbfb1e676e394aad85dc30a3ae08",
        2_398_744,
    ),
]


def sha256_of(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as file:
        for block in iter(lambda: file.read(1 << 20), b""):
            digest.update(block)
    return digest.hexdigest()


class ShortDownload(OSError):
    """The connection ended before the whole file came."""


def download(url: str, part: Path, size: int) -> None:
    """Fetches the file into `part`, going on from what `part` already holds when the server allows."""
    have = part.stat().st_size if part.exists() else 0
    if have >= size:
        part.unlink()
        have = 0
    headers = {"User-Agent": "vision-fetch"}
    if have:
        headers["Range"] = f"bytes={have}-"
    with urllib.request.urlopen(urllib.request.Request(url, headers=headers), timeout=60) as response:
        # 206: the rest of the file; 200: the server sends it all again, so start again.
        mode = "ab" if have and response.status == 206 else "wb"
        with part.open(mode) as file:
            for block in iter(lambda: response.read(1 << 20), b""):
                file.write(block)
    got = part.stat().st_size
    if got < size:
        raise ShortDownload(f"{got} of {size} bytes")


def fetch(source: str, target: Path, sha256: str, size: int) -> None:
    if target.exists() and target.stat().st_size == size and sha256_of(target) == sha256:
        print(f"ok       {target.name}")
        return

    url = f"https://huggingface.co/{REPOSITORY}/resolve/{REVISION}/{source}"
    part = target.with_suffix(target.suffix + ".part")
    print(f"fetching {target.name} ({size / 1e6:.0f} MB)")
    # A slow or broken link is tried again from the start; a wrong file (below) is not.
    for attempt in range(1, ATTEMPTS + 1):
        try:
            download(url, part, size)
            break
        except OSError as error:
            if attempt == ATTEMPTS:
                raise SystemExit(f"{target.name}: could not be downloaded ({error}).") from error
            print(f"retrying {target.name} after: {error}")
            time.sleep(5 * attempt)

    # The whole file came: a wrong sha256 now means a changed or damaged file, which is never used.
    found = sha256_of(part)
    if found != sha256:
        part.unlink()
        raise SystemExit(f"{target.name}: sha256 is {found}, expected {sha256}. Not kept.")
    part.replace(target)
    print(f"ok       {target.name}")


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--dir", default=str(Path(__file__).resolve().parent.parent / "models"))
    folder = Path(parser.parse_args().dir)
    folder.mkdir(parents=True, exist_ok=True)
    for source, name, sha256, size in FILES:
        fetch(source, folder / name, sha256, size)
    return 0


if __name__ == "__main__":
    sys.exit(main())
