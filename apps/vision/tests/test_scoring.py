import numpy as np
import pytest

from app.scoring import field_matches, field_scores, normalise, rank, softmax


def test_softmax_sums_to_one_and_survives_large_logits():
    scores = softmax(np.array([[1000.0, 999.0, 0.0]]))
    assert scores.sum() == pytest.approx(1.0)
    assert scores[0, 0] == pytest.approx(0.7311, abs=1e-4)
    assert not np.isnan(scores).any()


def test_normalise_gives_rows_of_length_one_and_keeps_zero_rows():
    rows = normalise(np.array([[3.0, 4.0], [0.0, 0.0]]))
    assert rows[0] == pytest.approx([0.6, 0.8])
    assert rows[1] == pytest.approx([0.0, 0.0])


def test_a_label_wins_for_the_photo_that_points_its_way():
    texts = normalise(np.eye(3))
    photo = normalise(np.array([[0.9, 0.1, 0.0]]))
    scores = field_scores(photo, texts, scale=10.0)
    assert scores.argmax() == 0
    assert scores.sum() == pytest.approx(1.0)


def test_the_score_is_the_mean_over_the_photos():
    texts = normalise(np.eye(2))
    first = field_scores(np.array([[1.0, 0.0]]), texts, scale=5.0)
    second = field_scores(np.array([[0.0, 1.0]]), texts, scale=5.0)
    both = field_scores(np.array([[1.0, 0.0], [0.0, 1.0]]), texts, scale=5.0)
    assert both == pytest.approx((first + second) / 2)
    assert both == pytest.approx([0.5, 0.5])


def test_a_larger_scale_makes_the_answer_surer():
    texts = normalise(np.eye(2))
    photo = normalise(np.array([[0.8, 0.6]]))
    assert field_scores(photo, texts, 100.0)[0] > field_scores(photo, texts, 1.0)[0]


def test_shapes_that_do_not_fit_are_refused():
    with pytest.raises(ValueError):
        field_scores(np.zeros((1, 3)), np.zeros((2, 4)), 1.0)
    with pytest.raises(ValueError):
        field_scores(np.zeros((0, 3)), np.zeros((2, 3)), 1.0)


def test_rank_returns_the_best_five_highest_first():
    labels = ["a", "b", "c", "d", "e", "f"]
    ranked = rank(labels, np.array([0.05, 0.4, 0.1, 0.3, 0.05, 0.1]))
    assert [item["label"] for item in ranked] == ["b", "d", "c", "f", "a"]
    assert ranked[0] == {"label": "b", "score": 0.4}


def test_rank_keeps_the_given_order_for_equal_scores_and_rounds():
    ranked = rank(["x", "y"], np.array([0.123456, 0.123456]))
    assert ranked == [{"label": "x", "score": 0.1235}, {"label": "y", "score": 0.1235}]


def test_rank_needs_one_score_per_label():
    with pytest.raises(ValueError):
        rank(["x"], np.array([0.5, 0.5]))


def test_a_match_does_not_depend_on_the_other_labels():
    photo = normalise(np.array([[0.6, 0.8, 0.0]]))
    texts = normalise(np.eye(3))
    alone = field_matches(photo, texts[:1], scale=10.0, bias=-5.0)
    together = field_matches(photo, texts, scale=10.0, bias=-5.0)
    assert together[0] == pytest.approx(alone[0])
    assert together[0] == pytest.approx(1 / (1 + np.exp(-(10.0 * 0.6 - 5.0))))


def test_a_photo_unlike_every_label_has_a_low_match_though_its_softmax_names_a_winner():
    photo = normalise(np.array([[0.05, 0.0, 1.0]]))
    texts = normalise(np.eye(3)[:2])
    assert field_scores(photo, texts, 117.33).max() > 0.99
    assert field_matches(photo, texts, 117.33, -12.93).max() < 0.001


def test_rank_carries_the_match_when_given():
    ranked = rank(["a", "b"], np.array([0.3, 0.7]), np.array([0.01, 0.2]))
    assert ranked == [{"label": "b", "score": 0.7, "match": 0.2}, {"label": "a", "score": 0.3, "match": 0.01}]
