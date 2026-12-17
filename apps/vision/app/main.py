"""The vision service: photos and lists of words in, scores out.

    GET  /health        {"ok": true, "model": "..."} once the model is loaded
    POST /v1/classify   multipart: `spec` (JSON, see spec.py) and 1 to 4 `images[]` (JPEG or WebP, 1 MB each);
                        answers each field's best five labels with `score` (against the other labels)
                        and `match` (on its own: does the photo fit the sentence at all), see scoring.py

It knows nothing about ads or the catalogue, and decides nothing: the API sends the labels and chooses
what to do with the scores. Only the API may call it: every request to /v1 carries the shared token
(VISION_TOKEN); with no token set, every such request is refused.
"""

from __future__ import annotations

import hmac
import os
import threading
import time
from contextlib import asynccontextmanager
from typing import Annotated, Protocol

import numpy as np
from fastapi import Depends, FastAPI, File, Form, Header, HTTPException, UploadFile

from .cache import TextCache
from .model import BadImage
from .scoring import field_matches, field_scores, rank
from .spec import BadSpec, parse

MAX_IMAGES = 4
MAX_IMAGE_BYTES = 1_000_000


class Embedder(Protocol):
    name: str
    scale: float
    bias: float

    def embed_images(self, images: list[bytes]) -> np.ndarray: ...

    def embed_texts(self, texts: list[str]) -> np.ndarray: ...


def authorised(authorization: Annotated[str | None, Header()] = None) -> None:
    token = os.environ.get("VISION_TOKEN", "")
    given = (authorization or "").removeprefix("Bearer ")
    if not token or not hmac.compare_digest(given.encode(), token.encode()):
        raise HTTPException(status_code=401, detail="not authorised")


def create_app(model: Embedder | None = None) -> FastAPI:
    """The application. Tests pass their own `model`; without one the real model loads at start."""

    @asynccontextmanager
    async def lifespan(app: FastAPI):
        if app.state.model is None:
            from .model import Model

            app.state.model = Model()
        yield

    app = FastAPI(title="vision", lifespan=lifespan, docs_url=None, redoc_url=None, openapi_url=None)
    app.state.model = model
    app.state.cache = TextCache()
    # One request at a time: the machine is small, and two at once would each take twice as long.
    app.state.busy = threading.Lock()

    @app.get("/health")
    def health() -> dict:
        return {"ok": True, "model": app.state.model.name}

    @app.post("/v1/classify", dependencies=[Depends(authorised)])
    def classify(
        spec: Annotated[str, Form()],
        images: Annotated[list[UploadFile], File(alias="images[]")],
    ) -> dict:
        try:
            fields = parse(spec)
        except BadSpec as error:
            raise HTTPException(status_code=422, detail=str(error)) from error

        if not 1 <= len(images) <= MAX_IMAGES:
            raise HTTPException(status_code=422, detail=f"between 1 and {MAX_IMAGES} images")
        photos = []
        for image in images:
            data = image.file.read(MAX_IMAGE_BYTES + 1)
            if len(data) > MAX_IMAGE_BYTES:
                raise HTTPException(status_code=422, detail=f"an image is over {MAX_IMAGE_BYTES} bytes")
            photos.append(data)

        started = time.perf_counter()
        with app.state.busy:
            engine: Embedder = app.state.model
            try:
                pictures = engine.embed_images(photos)
            except BadImage as error:
                raise HTTPException(status_code=422, detail="an image is not a JPEG or WebP photo") from error
            answer = {}
            for key, field in fields.items():
                texts = app.state.cache.vectors(field.texts(), engine.embed_texts)
                answer[key] = rank(
                    field.labels,
                    field_scores(pictures, texts, engine.scale),
                    field_matches(pictures, texts, engine.scale, engine.bias),
                )

        return {
            "model": engine.name,
            "photos": len(photos),
            "ms": round((time.perf_counter() - started) * 1000),
            "fields": answer,
        }

    return app


app = create_app()
