"""Text vectors kept in memory. The label lists come from the catalogue and rarely change, so after
the first request for a category almost every text is already here and a request costs only its photos.

Keyed by the sha256 of the full text (the prompt with the label in it). The oldest entries leave
when the cache is full; a restart empties it, and the first requests fill it again.
"""

from __future__ import annotations

import hashlib
from collections import OrderedDict
from collections.abc import Callable

import numpy as np

# 768 numbers of 4 bytes each: about 25 MB when full.
MAX_ENTRIES = 8000


def key_of(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


class TextCache:
    def __init__(self, max_entries: int = MAX_ENTRIES) -> None:
        self._entries: OrderedDict[str, np.ndarray] = OrderedDict()
        self._max = max_entries

    def __len__(self) -> int:
        return len(self._entries)

    def vectors(self, texts: list[str], embed: Callable[[list[str]], np.ndarray]) -> np.ndarray:
        """The vectors of `texts`, in order. `embed` is called once, with only the texts not held."""
        keys = [key_of(text) for text in texts]
        missing: dict[str, str] = {}
        for key, text in zip(keys, texts):
            if key not in self._entries:
                missing.setdefault(key, text)

        fresh: dict[str, np.ndarray] = {}
        if missing:
            made = embed(list(missing.values()))
            fresh = {key: made[index] for index, key in enumerate(missing)}

        rows = []
        for key in keys:
            if key in fresh:
                rows.append(fresh[key])
            else:
                rows.append(self._entries[key])
                self._entries.move_to_end(key)

        for key, vector in fresh.items():
            self._entries[key] = vector
        while len(self._entries) > self._max:
            self._entries.popitem(last=False)

        return np.stack(rows)
