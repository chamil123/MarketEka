"""How often the model is right, on photos whose answers we know (the gate before the flag goes on:
docs/marketplace-research/AI-PHOTO-SUGGESTIONS.md §9).

    python scripts/evaluate.py eval/photos.csv --url http://127.0.0.1:8600

The CSV has a header and three columns: file (a path, relative to the CSV), field (a catalogue field
with a photo prompt, such as vehicle_brand) and expected (the option's key, such as toyota or toyota_aqua).
One photo can have several rows, one per field. The token is read from VISION_TOKEN.

The prompts and labels are taken from the catalogue pack (data/catalogue/out/catalogue.json) the way the
API will build them: the English labels, no "Other", and for a model its brand's label in front.
For each field it prints top-1 and top-3 accuracy, the mean score and the lowest `match` of right
first answers, the mean score and the highest `match` of wrong ones (to set the API's min_confidence and
min_match), and the commonest confusions. Standard library only; each photo is sent on its own.

Photos here are the owner's own or partners' with their agreement. Never from another site.
"""

from __future__ import annotations

import argparse
import csv
import json
import mimetypes
import os
import sys
import urllib.request
import uuid
from collections import Counter, defaultdict
from pathlib import Path

PACK = Path(__file__).resolve().parents[3] / "data" / "catalogue" / "out" / "catalogue.json"


def is_other(key: str) -> bool:
    return key == "other" or key.endswith("_other")


def catalogue_fields(pack: Path) -> dict[str, dict]:
    """field key -> {"prompt", "labels", "keys"}: keys[i] is the option key behind labels[i]."""
    attributes = {item["key"]: item for item in json.loads(pack.read_text(encoding="utf-8"))["attributes"]}
    fields = {}
    for key, attribute in attributes.items():
        if not attribute.get("vision_prompt"):
            continue
        parent = attributes.get(attribute.get("depends_on") or "")
        parent_labels = {option["key"]: option["label_en"] for option in (parent or {}).get("options", [])}
        labels, keys = [], []
        for option in attribute["options"]:
            if is_other(option["key"]):
                continue
            label = option["label_en"]
            if parent:
                label = f"{parent_labels[option['parent']]} {label}"
            labels.append(label)
            keys.append(option["key"])
        fields[key] = {"prompt": attribute["vision_prompt"], "labels": labels, "keys": keys}
    return fields


def classify(url: str, token: str, photo: Path, spec: dict) -> dict:
    boundary = uuid.uuid4().hex
    kind = mimetypes.guess_type(photo.name)[0] or "image/jpeg"
    body = b"".join(
        [
            f'--{boundary}\r\nContent-Disposition: form-data; name="spec"\r\n\r\n'.encode(),
            json.dumps(spec).encode(),
            f'\r\n--{boundary}\r\nContent-Disposition: form-data; name="images[]"; filename="photo"\r\n'.encode(),
            f"Content-Type: {kind}\r\n\r\n".encode(),
            photo.read_bytes(),
            f"\r\n--{boundary}--\r\n".encode(),
        ]
    )
    request = urllib.request.Request(
        f"{url.rstrip('/')}/v1/classify",
        data=body,
        headers={"Authorization": f"Bearer {token}", "Content-Type": f"multipart/form-data; boundary={boundary}"},
    )
    with urllib.request.urlopen(request, timeout=120) as response:
        return json.load(response)


def report(rows: list[dict]) -> str:
    """rows: {"field", "expected", "ranked": [(key, score, match), ...]} -> the printed table."""
    by_field: dict[str, list[dict]] = defaultdict(list)
    for row in rows:
        by_field[row["field"]].append(row)

    lines = []
    for field, items in sorted(by_field.items()):
        first = sum(1 for item in items if item["ranked"][0][0] == item["expected"])
        three = sum(1 for item in items if item["expected"] in [entry[0] for entry in item["ranked"][:3]])
        right = [item["ranked"][0][1] for item in items if item["ranked"][0][0] == item["expected"]]
        wrong = [item["ranked"][0][1] for item in items if item["ranked"][0][0] != item["expected"]]
        right_match = [item["ranked"][0][2] for item in items if item["ranked"][0][0] == item["expected"]]
        wrong_match = [item["ranked"][0][2] for item in items if item["ranked"][0][0] != item["expected"]]
        confusions = Counter(
            (item["expected"], item["ranked"][0][0]) for item in items if item["ranked"][0][0] != item["expected"]
        )
        mean = lambda scores: f"{sum(scores) / len(scores):.2f}" if scores else "-"  # noqa: E731
        line = (
            f"{field}: {len(items)} photos, top-1 {first / len(items):.0%}, top-3 {three / len(items):.0%}, "
            f"mean score right {mean(right)}, wrong {mean(wrong)}"
        )
        if right_match and wrong_match:
            # min_match must sit between these two to keep the right answers and drop the wrong ones.
            line += f"; match lowest right {min(right_match):.6f} highest wrong {max(wrong_match):.6f}"
        lines.append(line)
        for (expected, given), count in confusions.most_common(5):
            lines.append(f"    {expected} read as {given}: {count}")
    return "\n".join(lines)


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("csv", type=Path)
    parser.add_argument("--url", default="http://127.0.0.1:8600")
    parser.add_argument("--pack", type=Path, default=PACK)
    arguments = parser.parse_args()
    token = os.environ.get("VISION_TOKEN", "")
    fields = catalogue_fields(arguments.pack)

    rows = []
    with arguments.csv.open(encoding="utf-8-sig", newline="") as file:
        for line in csv.DictReader(file):
            field, expected = line["field"].strip(), line["expected"].strip()
            if field not in fields:
                raise SystemExit(f"{field}: not a field with a photo prompt. Fields: {', '.join(sorted(fields))}")
            if expected not in fields[field]["keys"]:
                raise SystemExit(f"{line['file']}: {expected} is not an option of {field} the model is asked about")
            spec = {"fields": {field: {"prompt": fields[field]["prompt"], "labels": fields[field]["labels"]}}}
            answer = classify(arguments.url, token, arguments.csv.parent / line["file"].strip(), spec)
            key_of = dict(zip(fields[field]["labels"], fields[field]["keys"]))
            ranked = [(key_of[item["label"]], item["score"], item.get("match", 0.0)) for item in answer["fields"][field]]
            rows.append({"field": field, "expected": expected, "ranked": ranked})

    if not rows:
        raise SystemExit("the CSV has no rows")
    print(report(rows))
    return 0


if __name__ == "__main__":
    sys.exit(main())
