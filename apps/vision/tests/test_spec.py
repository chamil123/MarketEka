import json

import pytest

from app.spec import MAX_FIELDS, MAX_LABELS, BadSpec, parse


def spec(**fields):
    return json.dumps({"fields": fields})


def test_a_good_spec_gives_the_texts_to_embed():
    fields = parse(spec(vehicle_brand={"prompt": "a photo of a {} car", "labels": ["Toyota", "Nissan"]}))
    assert fields["vehicle_brand"].texts() == ["a photo of a Toyota car", "a photo of a Nissan car"]


def test_a_label_with_braces_is_put_in_as_written():
    fields = parse(spec(colour={"prompt": "a {} vehicle", "labels": ["{0}", "red"]}))
    assert fields["colour"].texts()[0] == "a {0} vehicle"


@pytest.mark.parametrize(
    "text",
    [
        "not json",
        "[]",
        json.dumps({"fields": {}}),
        json.dumps({"fields": []}),
        spec(**{"Bad Key": {"prompt": "a {}", "labels": ["a", "b"]}}),
        spec(brand="text"),
        spec(brand={"prompt": "no place", "labels": ["a", "b"]}),
        spec(brand={"prompt": "{} and {}", "labels": ["a", "b"]}),
        spec(brand={"prompt": "a {}" + "x" * 120, "labels": ["a", "b"]}),
        spec(brand={"prompt": "a {}", "labels": ["only one"]}),
        spec(brand={"prompt": "a {}", "labels": "a,b"}),
        spec(brand={"prompt": "a {}", "labels": ["a", ""]}),
        spec(brand={"prompt": "a {}", "labels": ["a", 3]}),
        spec(brand={"prompt": "a {}", "labels": ["a", "x" * 81]}),
        spec(brand={"prompt": "a {}", "labels": ["a", "a"]}),
        spec(brand={"prompt": "a {}", "labels": [str(n) for n in range(MAX_LABELS + 1)]}),
        spec(**{f"field_{n}": {"prompt": "a {}", "labels": ["a", "b"]} for n in range(MAX_FIELDS + 1)}),
        spec(**{f"field_{n}": {"prompt": "a {}", "labels": [str(m) for m in range(1400)]} for n in range(3)}),
    ],
)
def test_a_bad_spec_is_refused(text):
    with pytest.raises(BadSpec):
        parse(text)
