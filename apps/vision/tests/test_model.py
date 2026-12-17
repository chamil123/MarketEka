"""The real model. Slow, and skipped unless its files are there (python scripts/fetch_model.py):

    pytest -m slow

The pictures made here are plain colours and shapes, so the test needs nobody's photos. Photos put in
tests/photos/ (the owner's own or partners', never from another site) are also run, to see that real
photos of every size go through.
"""

import io
from pathlib import Path

import numpy as np
import pytest
from PIL import Image

from app.model import BadImage, Model, canonical, models_folder, pixels
from app.scoring import field_scores, rank

pytestmark = pytest.mark.slow

PHOTOS = Path(__file__).parent / "photos"


@pytest.fixture(scope="module")
def model():
    if not (models_folder() / "text_model_quantized.onnx").exists():
        pytest.skip("the model files are not here: python scripts/fetch_model.py")
    return Model()


def plain(colour, kind="JPEG"):
    out = io.BytesIO()
    Image.new("RGB", (480, 360), colour).save(out, kind)
    return out.getvalue()


def test_vectors_have_length_one_and_the_same_size(model):
    images = model.embed_images([plain((255, 0, 0)), plain((0, 0, 255), "WEBP")])
    texts = model.embed_texts(["a red square", "a blue square", "a photo of a Toyota Aqua"])
    assert images.shape == (2, 768)
    assert texts.shape == (3, 768)
    assert np.linalg.norm(images, axis=1) == pytest.approx([1.0, 1.0], abs=1e-4)
    assert np.linalg.norm(texts, axis=1) == pytest.approx([1.0, 1.0, 1.0], abs=1e-4)


def test_a_text_gets_the_same_vector_alone_or_in_a_batch(model):
    alone = model.embed_texts(["a photo of a Honda Vezel"])
    batch = model.embed_texts(["a photo of a Toyota Aqua", "a photo of a Honda Vezel"] + ["filler"] * 40)
    assert batch[1] == pytest.approx(alone[0], abs=1e-5)


def test_a_photo_gets_the_same_vector_alone_or_with_others(model):
    alone = model.embed_images([plain((200, 0, 0))])
    together = model.embed_images([plain((0, 0, 200)), plain((200, 0, 0)), plain((255, 255, 255))])
    assert together[1] == pytest.approx(alone[0], abs=1e-5)


@pytest.mark.parametrize(
    "colour, expected",
    [((220, 20, 20), "red"), ((20, 40, 220), "blue"), ((250, 250, 250), "white"), ((10, 10, 10), "black")],
)
def test_it_tells_plain_colours_apart(model, colour, expected):
    labels = ["red", "blue", "green", "white", "black", "yellow"]
    texts = model.embed_texts([f"a {label} picture" for label in labels])
    scores = field_scores(model.embed_images([plain(colour)]), texts, model.scale)
    assert rank(labels, scores)[0]["label"] == expected


def test_text_is_made_as_the_model_was_trained():
    assert canonical("  Saloon / sedan ") == "saloon sedan"
    assert canonical("Coupé") == "coupé"


def test_pixels_are_three_by_224_by_224_between_minus_one_and_one():
    values = pixels(plain((255, 0, 0)))
    assert values.shape == (3, 224, 224)
    assert values.min() >= -1.0 and values.max() <= 1.0


def test_what_is_not_a_photo_is_refused():
    with pytest.raises(BadImage):
        pixels(b"not a picture")
    png = io.BytesIO()
    Image.new("RGB", (8, 8)).save(png, "PNG")
    with pytest.raises(BadImage):
        pixels(png.getvalue())


def test_real_photos_go_through(model):
    photos = sorted(path for path in PHOTOS.iterdir() if path.suffix.lower() in (".jpg", ".jpeg", ".webp"))
    if not photos:
        pytest.skip("no photos in tests/photos/")
    labels = ["car", "motorbike", "three-wheeler", "house", "land", "phone"]
    texts = model.embed_texts([f"a photo of a {label}" for label in labels])
    for path in photos:
        scores = field_scores(model.embed_images([path.read_bytes()]), texts, model.scale)
        assert scores.sum() == pytest.approx(1.0, abs=1e-4), path.name


def test_a_plain_picture_matches_no_vehicle_sentence(model):
    texts = model.embed_texts(["a photo of a red vehicle", "a photo of a Toyota car", "a photo of a hatchback car"])
    from app.scoring import field_matches

    assert field_matches(model.embed_images([plain((200, 20, 20))]), texts, model.scale, model.bias).max() < 0.001
