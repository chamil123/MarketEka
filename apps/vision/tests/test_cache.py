import numpy as np

from app.cache import TextCache, key_of


def embedder(calls):
    def embed(texts):
        calls.append(list(texts))
        return np.array([[float(len(text)), 1.0] for text in texts], dtype=np.float32)

    return embed


def test_only_texts_not_held_are_embedded_and_the_order_is_kept():
    calls = []
    cache = TextCache()
    first = cache.vectors(["aa", "b"], embedder(calls))
    second = cache.vectors(["b", "cccc", "aa"], embedder(calls))
    assert calls == [["aa", "b"], ["cccc"]]
    assert first[:, 0].tolist() == [2.0, 1.0]
    assert second[:, 0].tolist() == [1.0, 4.0, 2.0]


def test_nothing_is_embedded_when_every_text_is_held():
    calls = []
    cache = TextCache()
    cache.vectors(["one", "two"], embedder(calls))
    cache.vectors(["two", "one"], embedder(calls))
    assert len(calls) == 1


def test_a_text_given_twice_is_embedded_once():
    calls = []
    rows = TextCache().vectors(["same", "same"], embedder(calls))
    assert calls == [["same"]]
    assert rows.shape == (2, 2)


def test_the_oldest_entries_leave_when_the_cache_is_full():
    calls = []
    cache = TextCache(max_entries=2)
    cache.vectors(["a", "bb"], embedder(calls))
    cache.vectors(["a"], embedder(calls))  # "a" was used last, so "bb" is now the oldest
    cache.vectors(["ccc"], embedder(calls))
    assert len(cache) == 2
    cache.vectors(["a"], embedder(calls))
    assert calls[-1] == ["ccc"]
    cache.vectors(["bb"], embedder(calls))
    assert calls[-1] == ["bb"]


def test_a_request_larger_than_the_cache_still_gets_all_its_vectors():
    rows = TextCache(max_entries=1).vectors(["a", "bb", "ccc"], embedder([]))
    assert rows[:, 0].tolist() == [1.0, 2.0, 3.0]


def test_the_key_is_the_sha256_of_the_text():
    assert key_of("a photo of a Toyota car") != key_of("a photo of a toyota car")
    assert len(key_of("x")) == 64
