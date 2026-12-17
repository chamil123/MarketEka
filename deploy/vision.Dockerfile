# syntax=docker/dockerfile:1
#
# The photo reader (apps/vision; D29): an open model (SigLIP base, 8-bit ONNX) that scores photos
# against the catalogue's words, for the posting form's suggestions. No PyTorch, no outside service:
# photos never leave the server. Built from the repository root on the server (arm64):
#
#   docker compose -f deploy/compose.yaml build vision
#
# The model files (about 210 MB) are fetched at build time from a pinned revision and checked against
# their sha256 (scripts/fetch_model.py); a changed file fails the build.

FROM python:3.12-slim AS model
WORKDIR /build
COPY apps/vision/scripts/fetch_model.py ./
RUN python -u fetch_model.py --dir /build/models

FROM python:3.12-slim
ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    PIP_NO_CACHE_DIR=1 \
    PIP_DISABLE_PIP_VERSION_CHECK=1 \
    VISION_MODELS=/app/models \
    VISION_THREADS=2 \
    OMP_NUM_THREADS=2
WORKDIR /app
# The model first: the packages below then download after it, not at the same time, so a slow
# link carries one download at a time (on 12 Dec 2026 a slow link starved pip while both ran).
COPY --from=model /build/models ./models
COPY apps/vision/requirements.txt ./
# A slow or broken link retries instead of failing the build (onnxruntime alone is about 28 MB).
RUN pip install --timeout 120 --retries 10 -r requirements.txt \
    && useradd --system --uid 10001 --no-create-home vision
COPY apps/vision/app ./app
USER vision
EXPOSE 8000
HEALTHCHECK --interval=30s --timeout=5s --start-period=90s --retries=3 \
    CMD python -c "import urllib.request; urllib.request.urlopen('http://127.0.0.1:8000/health', timeout=4)"
CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8000", "--workers", "1"]
