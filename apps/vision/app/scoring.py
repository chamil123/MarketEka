"""Scores from embeddings. Pure functions on arrays: no model, no files, so they are tested alone.

A field's labels compete with each other: for one photo, the score of a label is the softmax of the
scaled similarities over that field's labels. A label's score for the ad is its mean over the photos.

The softmax always names a winner, even for a photo with no car in it. So each label also gets its
`match`: SigLIP's own sigmoid of the similarity (with the model's bias), which says how well the
photo fits the sentence on its own, whatever the other labels. A plain coloured picture scores 0.0000
against "a photo of a red vehicle"; a crude drawing of a car about 0.03 (measured 12 Dec 2026).
Whether a score is good enough to show is not decided here (the API decides).
"""

from __future__ import annotations

import numpy as np

TOP = 5


def normalise(vectors: np.ndarray) -> np.ndarray:
    """Each row scaled to length 1. A row of zeros stays zeros."""
    vectors = np.asarray(vectors, dtype=np.float32)
    lengths = np.linalg.norm(vectors, axis=-1, keepdims=True)
    return vectors / np.maximum(lengths, 1e-12)


def softmax(logits: np.ndarray) -> np.ndarray:
    """Softmax over the last axis, safe for large logits."""
    logits = np.asarray(logits, dtype=np.float64)
    shifted = logits - logits.max(axis=-1, keepdims=True)
    powers = np.exp(shifted)
    return powers / powers.sum(axis=-1, keepdims=True)


def field_scores(images: np.ndarray, texts: np.ndarray, scale: float) -> np.ndarray:
    """One score per label: softmax over the labels for each photo, then the mean over the photos.

    images: [photos, size] and texts: [labels, size], both of length 1 per row.
    """
    images = np.asarray(images, dtype=np.float32)
    texts = np.asarray(texts, dtype=np.float32)
    if images.ndim != 2 or texts.ndim != 2 or images.shape[1] != texts.shape[1]:
        raise ValueError("images and texts must be two-dimensional with the same vector size")
    if images.shape[0] == 0 or texts.shape[0] == 0:
        raise ValueError("at least one photo and one label are needed")
    return softmax(scale * (images @ texts.T)).mean(axis=0)


def field_matches(images: np.ndarray, texts: np.ndarray, scale: float, bias: float) -> np.ndarray:
    """One number per label from 0 to 1: the sigmoid of each photo's scaled similarity plus the bias,
    averaged over the photos. Unlike the score, it does not depend on the other labels."""
    images = np.asarray(images, dtype=np.float64)
    texts = np.asarray(texts, dtype=np.float64)
    return (1.0 / (1.0 + np.exp(-(scale * (images @ texts.T) + bias)))).mean(axis=0)


def rank(
    labels: list[str], scores: np.ndarray, matches: np.ndarray | None = None, top: int = TOP
) -> list[dict[str, float | str]]:
    """The best `top` labels, highest first; equal scores keep the order the labels came in."""
    if len(labels) != len(scores) or (matches is not None and len(matches) != len(labels)):
        raise ValueError("one score per label is needed")
    order = sorted(range(len(labels)), key=lambda index: (-float(scores[index]), index))
    ranked: list[dict[str, float | str]] = []
    for index in order[:top]:
        item: dict[str, float | str] = {"label": labels[index], "score": round(float(scores[index]), 4)}
        if matches is not None:
            item["match"] = round(float(matches[index]), 6)
        ranked.append(item)
    return ranked
