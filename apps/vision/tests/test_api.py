"""The endpoint with a stand-in model: what is accepted, what is refused, and the answer's shape."""

import io
import json

import numpy as np
import pytest
from fastapi.testclient import TestClient
from PIL import Image

from app.main import create_app
from app.model import pixels
from app.scoring import normalise

TOKEN = "test-token"
BRANDS = {"prompt": "a photo of a {} car", "labels": ["Toyota", "Nissan", "Honda"]}


class StandIn:
    """Reads photos as the real model does, then says every photo is a red Toyota."""

    name = "stand-in"
    scale = 10.0
    bias = -5.0

    def __init__(self):
        self.texts_embedded = []

    def embed_images(self, images):
        for data in images:
            pixels(data)
        return normalise(np.array([[1.0, 0.0, 0.0]] * len(images)))

    def embed_texts(self, texts):
        self.texts_embedded.append(list(texts))
        rows = [[1.0, 0.0, 0.0] if ("Toyota" in text or "red" in text) else [0.0, 1.0, 0.0] for text in texts]
        return normalise(np.array(rows))


def photo(kind="JPEG", size=(64, 48)):
    out = io.BytesIO()
    Image.new("RGB", size, (200, 30, 30)).save(out, kind)
    return out.getvalue()


@pytest.fixture
def model():
    return StandIn()


@pytest.fixture
def client(model, monkeypatch):
    monkeypatch.setenv("VISION_TOKEN", TOKEN)
    return TestClient(create_app(model))


def classify(client, fields=None, images=None, token=TOKEN, spec=None):
    images = [photo()] if images is None else images
    return client.post(
        "/v1/classify",
        headers={"Authorization": f"Bearer {token}"} if token is not None else {},
        data={"spec": spec if spec is not None else json.dumps({"fields": fields or {"vehicle_brand": BRANDS}})},
        files=[("images[]", (f"{n}.jpg", data, "image/jpeg")) for n, data in enumerate(images)],
    )


def test_health_needs_no_token_and_names_the_model(client):
    answer = client.get("/health")
    assert answer.status_code == 200
    assert answer.json() == {"ok": True, "model": "stand-in"}


def test_scores_come_back_ranked_for_every_field(client):
    answer = classify(
        client,
        fields={"vehicle_brand": BRANDS, "colour": {"prompt": "a photo of a {} vehicle", "labels": ["blue", "red"]}},
        images=[photo(), photo("WEBP")],
    )
    assert answer.status_code == 200
    body = answer.json()
    assert body["model"] == "stand-in"
    assert body["photos"] == 2
    assert isinstance(body["ms"], int)
    assert [item["label"] for item in body["fields"]["vehicle_brand"]] == ["Toyota", "Nissan", "Honda"]
    assert body["fields"]["vehicle_brand"][0]["score"] > 0.99
    assert body["fields"]["vehicle_brand"][0]["match"] > body["fields"]["vehicle_brand"][1]["match"]
    assert 0 <= body["fields"]["vehicle_brand"][1]["match"] <= 1
    assert body["fields"]["colour"][0]["label"] == "red"
    assert sum(item["score"] for item in body["fields"]["colour"]) == pytest.approx(1.0, abs=1e-3)


def test_at_most_five_labels_come_back(client):
    labels = [f"Brand {n}" for n in range(9)]
    answer = classify(client, fields={"vehicle_brand": {"prompt": "a {} car", "labels": labels}})
    assert len(answer.json()["fields"]["vehicle_brand"]) == 5


def test_texts_are_embedded_once_and_then_come_from_the_cache(client, model):
    classify(client)
    classify(client)
    assert model.texts_embedded == [["a photo of a Toyota car", "a photo of a Nissan car", "a photo of a Honda car"]]


@pytest.mark.parametrize("token", [None, "", "wrong", TOKEN + "x"])
def test_a_request_without_the_token_is_refused(client, token):
    assert classify(client, token=token).status_code == 401


def test_with_no_token_set_every_request_is_refused(model, monkeypatch):
    monkeypatch.delenv("VISION_TOKEN", raising=False)
    client = TestClient(create_app(model))
    assert classify(client, token="").status_code == 401
    assert classify(client, token=None).status_code == 401


def test_a_bad_spec_is_422_with_the_reason(client):
    answer = classify(client, spec="{not json")
    assert answer.status_code == 422
    assert answer.json() == {"detail": "spec is not JSON"}
    assert classify(client, fields={"vehicle_brand": {"prompt": "no place", "labels": ["a", "b"]}}).status_code == 422


def test_too_many_images_is_422(client):
    assert classify(client, images=[photo()] * 4).status_code == 200
    assert classify(client, images=[photo()] * 5).status_code == 422


def test_no_image_is_422(client):
    answer = client.post(
        "/v1/classify",
        headers={"Authorization": f"Bearer {TOKEN}"},
        data={"spec": json.dumps({"fields": {"vehicle_brand": BRANDS}})},
    )
    assert answer.status_code == 422


def test_an_image_over_the_size_limit_is_422(client):
    big = photo() + b"\0" * 1_000_000
    assert classify(client, images=[big]).status_code == 422


def test_bytes_that_are_not_a_photo_are_422(client):
    answer = classify(client, images=[b"this is not a picture"])
    assert answer.status_code == 422
    assert answer.json() == {"detail": "an image is not a JPEG or WebP photo"}


def test_a_png_is_refused(client):
    assert classify(client, images=[photo("PNG")]).status_code == 422
