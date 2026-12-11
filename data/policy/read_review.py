"""Reads native speakers' work on the chat warnings back from a returned review workbook (K-4-06).

The workbook (Marketeka-policy-v1-review.xlsx, made by build.py) has three sheets for it:

  Chat test phrases   each phrase of the precision test: Phrase review OK (it sounds like a real message),
                      Change (with "Better phrase"), Remove, or Unsure
  New chat phrases    phrases the reviewers wrote: Expect (warn or harmless), Warning, Language, Phrase
  Chat trigger words  per warning and language: words to add and words to remove

A phrase a native speaker wrote, corrected or found natural becomes source "native"; K-4-06 is done
when every phrase is, and the API's precision test passes.

Usage: python -X utf8 read_review.py <returned.xlsx> [--apply] [--src <folder>]
Lists every change and every problem. With --apply, and only if there is no problem, it writes
src/chat_phrases.csv and src/chat_terms.csv; then run build.py, catalogue:import and the API's
ChatWarningPrecisionTest, and change the words until every phrase passes.
"""
import argparse
import re
import sys
from pathlib import Path

ROOT = Path(__file__).parent
sys.path.insert(0, str(ROOT / "src"))
sys.path.insert(0, str(ROOT.parent / "_shared"))
from chat_lists import LANGS, chat_terms, chat_test_phrases, write_rows  # noqa: E402
from review import SINHALA, TAMIL  # noqa: E402

PHRASE_FIELDS = ["expect", "warning", "lang", "phrase", "source"]
TERM_FIELDS = ["warning", "lang", "term"]


def cells(sheet):
    """The sheet's rows as dicts keyed by the header row, blank cells as ''."""
    rows = list(sheet.iter_rows(values_only=True))
    if not rows:
        return []
    head = [str(h or "").strip() for h in rows[0]]
    return [{h: ("" if v is None else str(v).strip()) for h, v in zip(head, row)} for row in rows[1:]]


def script_problem(lang, text):
    if lang == "si" and not SINHALA.search(text):
        return "has no Sinhala letters"
    if lang == "ta" and not TAMIL.search(text):
        return "has no Tamil letters"
    if lang in ("en", "latn") and (SINHALA.search(text) or TAMIL.search(text)):
        return f"should be in English letters ({lang})"
    return None


def words(cell):
    return [w.strip() for w in re.split(r"[\n,;]+", cell) if w.strip()]


def read(workbook_path, phrases, terms, warnings):
    from openpyxl import load_workbook

    book = load_workbook(workbook_path, read_only=True, data_only=True)
    changes, problems = [], []
    phrases = [dict(p) for p in phrases]
    index = {(p["expect"], p["warning"], p["lang"], p["phrase"]): p for p in phrases}

    # 1. The existing phrases, reviewed.
    for n, row in enumerate(cells(book["Chat test phrases"]), 2):
        key = (row.get("Expect", ""), row.get("Warning", ""), row.get("Language", ""), row.get("Phrase", ""))
        verdict, better = row.get("Phrase review", "").lower(), row.get("Better phrase", "")
        if not verdict or verdict == "unsure":
            continue
        phrase = index.get(key)
        if phrase is None:
            problems.append(f"Chat test phrases row {n}: the phrase is not in the pack any more (was the white column edited?)")
            continue
        if verdict == "ok":
            if phrase["source"] != "native":
                phrase["source"] = "native"
                changes.append(f"natural: [{key[2]}] {key[3]}")
        elif verdict == "remove":
            phrase["remove"] = True
            changes.append(f"removed: [{key[2]}] {key[3]}")
        elif verdict == "change":
            problem = "says Change but gives no better phrase" if not better else script_problem(key[2], better)
            if problem:
                problems.append(f"Chat test phrases row {n}: {problem}")
                continue
            changes.append(f"changed: [{key[2]}] {key[3]}  ->  {better}")
            phrase.update(phrase=better, source="native")
        else:
            problems.append(f"Chat test phrases row {n}: '{row.get('Phrase review')}' is not OK, Change, Remove or Unsure")

    # 2. New phrases.
    for n, row in enumerate(cells(book["New chat phrases"]), 2):
        text = row.get("Phrase", "")
        if not text:
            continue
        expect, warning, lang = row.get("Expect", "").lower(), row.get("Warning", ""), row.get("Language", "").lower()
        problem = None
        if expect not in ("warn", "harmless"):
            problem = "Expect must be warn or harmless"
        elif expect == "warn" and warning not in warnings:
            problem = f"Warning must be one of {', '.join(warnings)}"
        elif lang not in LANGS:
            problem = "Language must be en, latn, si or ta"
        else:
            problem = script_problem(lang, text)
        if problem:
            problems.append(f"New chat phrases row {n}: {problem}")
            continue
        key = (expect, warning if expect == "warn" else "", lang, text)
        if key in index:
            continue
        new = dict(expect=key[0], warning=key[1], lang=lang, phrase=text, source="native")
        phrases.append(new)
        index[key] = new
        changes.append(f"new {expect}{' (' + warning + ')' if expect == 'warn' else ''}: [{lang}] {text}")

    # 3. Trigger words.
    terms = {k: {lang: list(v.get(lang, [])) for lang in LANGS} for k, v in terms.items()}
    for n, row in enumerate(cells(book["Chat trigger words"]), 2):
        warning, lang = row.get("Warning", ""), row.get("Language", "")
        adds, removes = words(row.get("Words to add", "")), words(row.get("Words to remove", ""))
        if not adds and not removes:
            continue
        if warning not in terms or lang not in LANGS:
            problems.append(f"Chat trigger words row {n}: unknown warning or language (was a white column edited?)")
            continue
        for word in adds:
            word = word.lower() if lang in ("en", "latn") else word
            problem = script_problem(lang, word)
            if problem:
                problems.append(f"Chat trigger words row {n}: '{word}' {problem}")
            elif word not in terms[warning][lang]:
                terms[warning][lang].append(word)
                changes.append(f"word added to {warning} [{lang}]: {word}")
        for word in removes:
            word = word.lower() if lang in ("en", "latn") else word
            if word in terms[warning][lang]:
                terms[warning][lang].remove(word)
                changes.append(f"word removed from {warning} [{lang}]: {word}")
            else:
                problems.append(f"Chat trigger words row {n}: '{word}' is not a word of {warning} [{lang}]")
        if not terms[warning][lang]:
            problems.append(f"Chat trigger words row {n}: {warning} would have no {lang} words left")

    return [p for p in phrases if not p.get("remove")], terms, changes, problems


def main():
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("workbook")
    parser.add_argument("--apply", action="store_true", help="write the changes into the pack's CSV files")
    parser.add_argument("--src", default=str(ROOT / "src"), help="the folder of chat_phrases.csv and chat_terms.csv")
    args = parser.parse_args()
    src = Path(args.src)

    from notices import CHAT_WARNINGS
    warnings = [k for k, w in CHAT_WARNINGS.items() if w["detect"] == "terms"]
    phrases, terms, changes, problems = read(args.workbook, chat_test_phrases(src / "chat_phrases.csv"), chat_terms(src / "chat_terms.csv"), warnings)

    for c in changes:
        print("  " + c)
    for p in problems:
        print("PROBLEM: " + p)
    native = sum(1 for p in phrases if p["source"] == "native")
    print(f"\n{len(changes)} change(s), {len(problems)} problem(s); {native} of {len(phrases)} phrases by native speakers after them.")
    if problems:
        print("Nothing written: fix the problems in the workbook (or here) first.")
        return 1
    if args.apply:
        write_rows(src / "chat_phrases.csv", PHRASE_FIELDS, [{k: p[k] for k in PHRASE_FIELDS} for p in phrases])
        write_rows(src / "chat_terms.csv", TERM_FIELDS,
                   [dict(warning=k, lang=lang, term=t) for k, by_lang in terms.items() for lang in LANGS for t in by_lang[lang]])
        print(f"Written to {src}. Next: python -X utf8 build.py, php artisan catalogue:import, and the API's ChatWarningPrecisionTest.")
    elif changes:
        print("Not written: run again with --apply.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
