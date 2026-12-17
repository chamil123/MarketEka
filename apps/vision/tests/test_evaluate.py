"""The evaluation script's own logic: labels from the catalogue pack, and the report."""

import importlib.util
from pathlib import Path

import pytest

path = Path(__file__).resolve().parent.parent / "scripts" / "evaluate.py"
spec = importlib.util.spec_from_file_location("evaluate", path)
evaluate = importlib.util.module_from_spec(spec)
spec.loader.exec_module(evaluate)


@pytest.fixture(scope="module")
def fields():
    if not evaluate.PACK.exists():
        pytest.skip("the catalogue pack is not built")
    return evaluate.catalogue_fields(evaluate.PACK)


def test_fields_with_a_photo_prompt_come_from_the_pack(fields):
    assert "vehicle_brand" in fields and "colour" in fields
    assert "condition" not in fields and "fuel" not in fields
    brand = fields["vehicle_brand"]
    assert brand["prompt"].count("{}") == 1
    assert brand["labels"][brand["keys"].index("toyota")] == "Toyota"


def test_other_is_never_a_label(fields):
    for field in fields.values():
        assert not any(evaluate.is_other(key) for key in field["keys"])
        assert len(field["labels"]) == len(field["keys"]) == len(set(field["labels"]))


def test_a_model_is_asked_with_its_brand_in_front(fields):
    models = fields["vehicle_model"]
    assert models["labels"][models["keys"].index("toyota_aqua")] == "Toyota Aqua"


def test_the_report_counts_first_and_top_three_answers():
    rows = [
        {"field": "colour", "expected": "red", "ranked": [("red", 0.9, 0.2), ("orange", 0.1, 0.0)]},
        {"field": "colour", "expected": "grey", "ranked": [("silver", 0.6, 0.01), ("grey", 0.3, 0.0), ("white", 0.1, 0.0)]},
        {"field": "colour", "expected": "blue", "ranked": [("black", 0.5, 0.002), ("grey", 0.2, 0.0), ("green", 0.2, 0.0), ("blue", 0.1, 0.0)]},
        {"field": "colour", "expected": "white", "ranked": [("white", 0.7, 0.05), ("silver", 0.3, 0.0)]},
    ]
    text = evaluate.report(rows)
    assert "colour: 4 photos, top-1 50%, top-3 75%, mean score right 0.80, wrong 0.55; match lowest right 0.050000 highest wrong 0.010000" in text
    assert "grey read as silver: 1" in text


def test_the_report_leaves_out_match_when_every_answer_was_right():
    text = evaluate.report([{"field": "colour", "expected": "red", "ranked": [("red", 0.9, 0.2)]}])
    assert text == "colour: 1 photos, top-1 100%, top-3 100%, mean score right 0.90, wrong -"
