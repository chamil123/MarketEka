"""The model: SigLIP base (patch 16, 224 px), 8-bit ONNX, run by onnxruntime on the CPU.

Loaded once when the service starts. It turns photos and texts into vectors of the same size;
`scoring.py` compares them. The files come from `scripts/fetch_model.py`.
"""

from __future__ import annotations

import io
import os
import re
import string
import warnings
from pathlib import Path

import numpy as np
from PIL import Image

from .scoring import normalise

NAME = "siglip-base-patch16-224/onnx-int8"

# The model's own learned scale and bias for similarities (exp(logit_scale) and logit_bias), read
# from the published weights (google/siglip-base-patch16-224, model.safetensors, 12 Dec 2026). The bias
# leaves the softmax unchanged (it is the same for every label); it is used for the `match`.
LOGIT_SCALE = 117.33
LOGIT_BIAS = -12.93

IMAGE_SIDE = 224
TEXT_LENGTH = 64
PAD_ID = 1  # "</s>", which SigLIP also pads with
FORMATS = ("JPEG", "WEBP")

# A photo sent here is a 480 px thumbnail. Anything that unpacks to far more is refused before it is unpacked.
Image.MAX_IMAGE_PIXELS = 16_000_000

_PUNCTUATION = str.maketrans("", "", string.punctuation)
_SPACES = re.compile(r"\s+")


class BadImage(ValueError):
    """The bytes are not a JPEG or WebP picture we can read."""


def canonical(text: str) -> str:
    """Text as SigLIP was trained on it: lower case, no punctuation, single spaces."""
    return _SPACES.sub(" ", text.translate(_PUNCTUATION)).strip().lower()


def pixels(data: bytes) -> np.ndarray:
    """One photo as the model wants it: 3 x 224 x 224, values from -1 to 1."""
    try:
        with warnings.catch_warnings():
            warnings.simplefilter("error", Image.DecompressionBombWarning)
            with Image.open(io.BytesIO(data), formats=FORMATS) as image:
                picture = image.convert("RGB").resize((IMAGE_SIDE, IMAGE_SIDE), Image.Resampling.BICUBIC)
    except Exception as error:  # Pillow raises many kinds; all mean "not a usable photo"
        raise BadImage(str(error)) from error
    values = np.asarray(picture, dtype=np.float32) / 255.0
    return ((values - 0.5) / 0.5).transpose(2, 0, 1)


def models_folder() -> Path:
    return Path(os.environ.get("VISION_MODELS") or Path(__file__).resolve().parent.parent / "models")


class Model:
    name = NAME
    scale = LOGIT_SCALE
    bias = LOGIT_BIAS

    def __init__(self, folder: Path | None = None, threads: int | None = None) -> None:
        # Imported here so the tests of everything else run without the model's libraries loaded.
        import onnxruntime
        from tokenizers import Tokenizer

        folder = folder or models_folder()
        options = onnxruntime.SessionOptions()
        options.intra_op_num_threads = threads or int(os.environ.get("VISION_THREADS", "2"))
        options.inter_op_num_threads = 1
        providers = ["CPUExecutionProvider"]

        self._vision = onnxruntime.InferenceSession(
            str(folder / "vision_model_quantized.onnx"), sess_options=options, providers=providers
        )
        self._text = onnxruntime.InferenceSession(
            str(folder / "text_model_quantized.onnx"), sess_options=options, providers=providers
        )
        self._tokenizer = Tokenizer.from_file(str(folder / "tokenizer.json"))
        self._tokenizer.enable_truncation(max_length=TEXT_LENGTH)
        self._tokenizer.enable_padding(length=TEXT_LENGTH, pad_id=PAD_ID, pad_token="</s>")

    # One photo and one text a run, never a batch: the 8-bit model scales its numbers over the whole
    # batch, so a text's vector would depend on the texts beside it (a cosine of 0.977 between the
    # two, measured 12 Dec 2026), and cached vectors would not match fresh ones. Alone is also no
    # slower here: a batch is padded to the longest text.

    def embed_images(self, images: list[bytes]) -> np.ndarray:
        """[photos, size], each row of length 1. Raises BadImage for bytes that are not a photo."""
        batches = [pixels(data)[np.newaxis] for data in images]
        rows = [self._vision.run(["pooler_output"], {"pixel_values": batch})[0] for batch in batches]
        return normalise(np.concatenate(rows))

    def embed_texts(self, texts: list[str]) -> np.ndarray:
        """[texts, size], each row of length 1."""
        rows = []
        for text in texts:
            ids = np.asarray([self._tokenizer.encode(canonical(text)).ids], dtype=np.int64)
            rows.append(self._text.run(["pooler_output"], {"input_ids": ids})[0])
        return normalise(np.concatenate(rows))
