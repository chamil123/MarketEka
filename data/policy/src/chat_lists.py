"""The chat warnings' trigger words and test phrases (K-4-05, K-4-06).

They live in two CSV files rather than in Python, because native speakers change them through the
review workbook and `review.py` writes their changes back here:

  chat_terms.csv    warning, lang, term          the words that set a warning off
  chat_phrases.csv  expect, warning, lang,       messages for the precision test: "warn" ones must
                    phrase, source               set off their warning, "harmless" ones none.
                                                 source: "claude" (a draft) or "native" (written or
                                                 corrected by a native speaker; K-4-06 is done when
                                                 every phrase is)

lang is en (English), latn (Sinhala or Tamil typed in English letters), si or ta.
"""
import csv
from pathlib import Path

HERE = Path(__file__).parent
LANGS = ("en", "latn", "si", "ta")
SOURCES = ("claude", "native")
TERMS_FILE = HERE / "chat_terms.csv"
PHRASES_FILE = HERE / "chat_phrases.csv"


def read_rows(path):
    with open(path, newline="", encoding="utf-8") as fh:
        return list(csv.DictReader(fh))


def write_rows(path, fields, rows):
    with open(path, "w", newline="", encoding="utf-8") as fh:
        writer = csv.DictWriter(fh, fieldnames=fields, lineterminator="\n")
        writer.writeheader()
        writer.writerows(rows)


def chat_terms(path=TERMS_FILE):
    """warning -> lang -> [terms], in the file's order."""
    terms = {}
    for row in read_rows(path):
        terms.setdefault(row["warning"], {lang: [] for lang in LANGS}).setdefault(row["lang"], []).append(row["term"])
    return terms


def chat_test_phrases(path=PHRASES_FILE):
    """The rows of chat_phrases.csv: dicts with expect, warning, lang, phrase and source."""
    return read_rows(path)
