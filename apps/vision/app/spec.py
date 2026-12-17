"""The `spec` part of a request, checked: which fields to score, each with a prompt and its labels.

    { "fields": { "vehicle_brand": { "prompt": "a photo of a {} car", "labels": ["Toyota", "Nissan"] } } }

Anything outside the limits is refused whole (the endpoint answers 422): the API builds the spec from the
catalogue, so a bad one is a fault to see, not to work round.
"""

from __future__ import annotations

import json
import re
from dataclasses import dataclass

MAX_FIELDS = 20
MAX_LABELS = 1500  # in one field; brand and model pairs of a category are a few hundred
MAX_LABELS_IN_ALL = 4000
MAX_LABEL_LENGTH = 80
MAX_PROMPT_LENGTH = 120
PLACE = "{}"

_KEY = re.compile(r"^[a-z][a-z0-9_]{0,63}$")


class BadSpec(ValueError):
    """The spec is not usable; the message says why."""


@dataclass(frozen=True)
class FieldSpec:
    prompt: str
    labels: list[str]

    def texts(self) -> list[str]:
        return [self.prompt.replace(PLACE, label) for label in self.labels]


def parse(text: str) -> dict[str, FieldSpec]:
    try:
        data = json.loads(text)
    except ValueError as error:
        raise BadSpec("spec is not JSON") from error

    fields = data.get("fields") if isinstance(data, dict) else None
    if not isinstance(fields, dict) or not fields:
        raise BadSpec("spec.fields must be an object with at least one field")
    if len(fields) > MAX_FIELDS:
        raise BadSpec(f"at most {MAX_FIELDS} fields")

    parsed: dict[str, FieldSpec] = {}
    in_all = 0
    for key, field in fields.items():
        if not _KEY.match(key):
            raise BadSpec(f"field key {key!r} is not a catalogue key")
        if not isinstance(field, dict):
            raise BadSpec(f"{key}: must be an object")

        prompt = field.get("prompt")
        if not isinstance(prompt, str) or prompt.count(PLACE) != 1 or len(prompt) > MAX_PROMPT_LENGTH:
            raise BadSpec(f"{key}: prompt must have exactly one {PLACE} and at most {MAX_PROMPT_LENGTH} characters")

        labels = field.get("labels")
        if not isinstance(labels, list) or not 2 <= len(labels) <= MAX_LABELS:
            raise BadSpec(f"{key}: between 2 and {MAX_LABELS} labels")
        for label in labels:
            if not isinstance(label, str) or not label.strip() or len(label) > MAX_LABEL_LENGTH:
                raise BadSpec(f"{key}: a label must be text of 1 to {MAX_LABEL_LENGTH} characters")
        if len(set(labels)) != len(labels):
            raise BadSpec(f"{key}: a label is repeated")

        in_all += len(labels)
        parsed[key] = FieldSpec(prompt=prompt, labels=labels)

    if in_all > MAX_LABELS_IN_ALL:
        raise BadSpec(f"at most {MAX_LABELS_IN_ALL} labels in all")
    return parsed
