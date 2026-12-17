"""Builds policy pack v1 (backlog K-0-14) from src/ and checks it against the catalogue.

Outputs
  out/rule_codes.csv          the `rule_codes` table (11 §4): code, title, explanation, fix hint in three languages
  out/safety_notices.csv      `safety_notices`: title, short box text and checklist per key
  out/chat_warnings.csv       MSG-04 warning texts, who sees each and how it is found (K-4-05)
  out/chat_triggers.csv       the words that set off a chat warning (K-4-05; precision test K-4-06)
  out/screening_terms.csv     terms that hold an ad for review (K-2-17)
  out/pages.csv               `pages`: the help pages and the about page (K-4-21)
  out/canned_replies.csv      ready sentences for moderators' notes to sellers (K-L-04)
  out/policy.json             all of the above, plus sanctions, appeals and the rules-page introduction
  Marketeka-policy-v1-review.xlsx

Usage: python -X utf8 build.py
"""
import csv
import json
import re
import sys
from datetime import date
from pathlib import Path

ROOT = Path(__file__).parent
sys.path.insert(0, str(ROOT / "src"))
sys.path.insert(0, str(ROOT.parent / "_shared"))
from chat_lists import LANGS, SOURCES  # noqa: E402
from notices import CHAT_TEST_PHRASES, CHAT_WARNINGS, NOTICES, SCREENING  # noqa: E402
from pages import PAGES  # noqa: E402
from replies import REPLIES  # noqa: E402
from review import SINHALA, TAMIL, check_text, lang_review_columns, make_workbook  # noqa: E402
from rules import APPEALS, GROUPS, PAGE_INTRO, RULES, SANCTIONS  # noqa: E402

VERSION = "1.0-draft"
OUT = ROOT / "out"
CATALOGUE = ROOT.parent / "catalogue" / "out"
errors, warnings = [], []

# ---------------------------------------------------------------- rules
codes = {}
for r in RULES:
    c = r["code"]
    if c in codes:
        errors.append(f"{c}: duplicate code")
    codes[c] = r
    if not re.fullmatch(r"[PGCDFALR]\d{2}", c):
        errors.append(f"{c}: code must be a group letter and two digits")
    if r["decision"] not in ("return", "remove", "account"):
        errors.append(f"{c}: unknown decision {r['decision']}")
    if r["severity"] not in ("minor", "major", "severe"):
        errors.append(f"{c}: unknown severity {r['severity']}")
    if r["detect"] not in ("manual", "keyword", "risk", "system", "report"):
        errors.append(f"{c}: unknown detect {r['detect']}")
    if r["decision"] == "return" and r["severity"] == "severe":
        errors.append(f"{c}: a severe rule cannot be fixed by returning the ad")
    if r["decision"] != "account" and not r["fix"]:
        errors.append(f"{c}: needs a fix hint")
    if not r["basis"]:
        errors.append(f"{c}: needs a basis")
    if not isinstance(r["appealable"], bool):
        errors.append(f"{c}: appealable must be True or False")
    elif not r["appealable"] and "appeal" not in r["note"].lower():
        errors.append(f"{c}: not appealable, so its note must say which route applies instead")
    for part in ("title", "why") + (("fix",) if r["fix"] else ()):
        check_text(f"{c} {part}", *r[part], errors)
for g, label in GROUPS.items():
    check_text(f"group {g}", *label, errors)
for i, t in enumerate(PAGE_INTRO, 1):
    check_text(f"page intro {i}", *t, errors)

# categories named by rules must exist in the catalogue
cat_rows = list(csv.DictReader(open(CATALOGUE / "categories.csv", encoding="utf-8")))
cat_keys = {r["key"] for r in cat_rows}
for r in RULES:
    if r["applies"] != "all":
        for k in r["applies"]:
            if k not in cat_keys:
                errors.append(f"{r['code']}: category {k} is not in the catalogue")

# ---------------------------------------------------------------- notices and warnings
for key, n in NOTICES.items():
    check_text(f"notice {key} title", *n.get("title", ("", "", "")), errors)
    check_text(f"notice {key} short", *n["short"], errors)
    for i, item in enumerate(n["checklist"], 1):
        check_text(f"notice {key} checklist {i}", *item, errors)
    if not n.get("basis"):
        errors.append(f"notice {key}: needs a basis")
used = {r["safety_notice"] for r in cat_rows}
for k in sorted(used - set(NOTICES)):
    errors.append(f"catalogue uses safety notice '{k}', which has no text")
for k in sorted(set(NOTICES) - used - {"delivery"}):
    warnings.append(f"safety notice '{k}' is not used by any category")
for key, w in CHAT_WARNINGS.items():
    check_text(f"chat warning {key}", *w["text"], errors)
    if w["shown_to"] not in ("both", "buyer", "seller", "recipient"):
        errors.append(f"chat warning {key}: unknown shown_to {w['shown_to']}")
    if w["detect"] not in ("first", "link", "terms"):
        errors.append(f"chat warning {key}: unknown detect {w['detect']}")
    if (w["detect"] == "terms") != bool(w["terms"]):
        errors.append(f"chat warning {key}: terms are given exactly when detect is 'terms'")
    if w["detect"] == "terms" and not w.get("false_positives"):
        errors.append(f"chat warning {key}: say what ordinary messages the terms catch")
    for lang, terms in (w["terms"] or {}).items():
        if lang not in ("en", "latn", "si", "ta") or not terms:
            errors.append(f"chat warning {key}: terms in en, latn, si and ta, each non-empty ({lang})")
        for t in terms:
            if lang in ("en", "latn") and (t != t.lower() or not re.fullmatch(r"[a-z0-9 '\-]+", t)):
                errors.append(f"chat warning {key}: '{t}' must be lower-case Latin")
            if lang == "si" and not SINHALA.search(t):
                errors.append(f"chat warning {key}: '{t}' is not Sinhala")
            if lang == "ta" and not TAMIL.search(t):
                errors.append(f"chat warning {key}: '{t}' is not Tamil")
    if w["terms"] and set(w["terms"]) != {"en", "latn", "si", "ta"}:
        errors.append(f"chat warning {key}: terms needed in en, latn, si and ta")
# The precision test's phrases (chat_phrases.csv, K-4-06).
seen_phrases = set()
for row in CHAT_TEST_PHRASES:
    where = f"test phrase '{row['phrase']}'"
    if row["expect"] not in ("warn", "harmless"):
        errors.append(f"{where}: expect is warn or harmless")
    elif row["expect"] == "warn" and (row["warning"] not in CHAT_WARNINGS or CHAT_WARNINGS[row["warning"]]["detect"] == "first"):
        errors.append(f"{where}: '{row['warning']}' is not a warning found in a message")
    elif row["expect"] == "harmless" and row["warning"]:
        errors.append(f"{where}: a harmless phrase names no warning")
    if row["lang"] not in LANGS or not row["phrase"].strip():
        errors.append(f"{where}: language en, latn, si or ta, and some words")
    elif row["lang"] == "si" and not SINHALA.search(row["phrase"]):
        errors.append(f"{where}: no Sinhala letters")
    elif row["lang"] == "ta" and not TAMIL.search(row["phrase"]):
        errors.append(f"{where}: no Tamil letters")
    elif row["lang"] in ("en", "latn") and (SINHALA.search(row["phrase"]) or TAMIL.search(row["phrase"])):
        errors.append(f"{where}: English letters only for {row['lang']}")
    if row["source"] not in SOURCES:
        errors.append(f"{where}: source is claude or native")
    key = (row["expect"], row["warning"], row["lang"], row["phrase"].strip())
    if key in seen_phrases:
        errors.append(f"{where}: twice")
    seen_phrases.add(key)
for key, w in CHAT_WARNINGS.items():
    if w["detect"] == "terms":
        langs = {r["lang"] for r in CHAT_TEST_PHRASES if r["expect"] == "warn" and r["warning"] == key}
        if langs != set(LANGS):
            errors.append(f"chat warning {key}: test phrases needed in en, latn, si and ta (has {sorted(langs)})")
native = sum(1 for r in CHAT_TEST_PHRASES if r["source"] == "native")
if native < len(CHAT_TEST_PHRASES):
    warnings.append(f"K-4-06: {native} of {len(CHAT_TEST_PHRASES)} chat test phrases are written by native speakers; "
                    "the rest are Claude's draft (review workbook, then read_review.py)")

# ---------------------------------------------------------------- screening terms
for code, s in SCREENING.items():
    if code not in codes:
        errors.append(f"screening terms for unknown code {code}")
    if not s.get("false_positives"):
        errors.append(f"screening {code}: say what ordinary uses the terms catch")
    for t in s["si"]:
        if not SINHALA.search(t):
            errors.append(f"screening {code}: '{t}' is not Sinhala")
        check_text(f"screening {code} si term", "x", t, "த", errors, need_script=False)
    for t in s["ta"]:
        if not TAMIL.search(t):
            errors.append(f"screening {code}: '{t}' is not Tamil")
    for t in s["en"] + s["latn"]:
        if t != t.lower() or not re.fullmatch(r"[a-z0-9 '\-]+", t):
            errors.append(f"screening {code}: '{t}' must be lower-case Latin")
for code, r in codes.items():
    if r["detect"] == "keyword" and code not in SCREENING:
        errors.append(f"{code}: detect is 'keyword' but there are no screening terms")
    if code in SCREENING and r["detect"] != "keyword":
        errors.append(f"{code}: has screening terms but detect is '{r['detect']}'")

# screening terms that equal a brand, model or option name in the catalogue will hold ordinary ads
opt_rows = list(csv.DictReader(open(CATALOGUE / "options.csv", encoding="utf-8")))
names = {o["label_en"].lower(): o for o in opt_rows}
for code, s in SCREENING.items():
    for t in s["en"] + s["latn"]:
        for name, o in names.items():
            if re.search(r"\b" + re.escape(t) + r"\b", name):
                warnings.append(f"screening {code}: '{t}' matches catalogue option '{o['label_en']}' ({o['attribute']}): "
                                "restrict by category or check the false-positive note")

# ---------------------------------------------------------------- help and about pages (K-4-21)
for key, pg in PAGES.items():
    if not re.fullmatch(r"[a-z][a-z0-9-]{1,39}", key):
        errors.append(f"page {key}: key must be lower-case letters, digits and hyphens (it is the page's address)")
    if pg["group"] not in ("help", "about"):
        errors.append(f"page {key}: unknown group {pg['group']}")
    check_text(f"page {key} title", *pg["title"], errors)
    check_text(f"page {key} summary", *pg["summary"], errors)
    if not pg["body"]:
        errors.append(f"page {key}: needs a body")
    for i, block in enumerate(pg["body"], 1):
        check_text(f"page {key} block {i}", *block, errors)
        kinds = set()
        for lang, text in zip(("en", "si", "ta"), block):
            if "\n\n" in text:
                errors.append(f"page {key} block {i}: one block per entry ({lang} has a blank line)")
            lines = text.split("\n")
            kind = "heading" if text.startswith("## ") else "list" if all(l.startswith("- ") for l in lines) else "paragraph"
            if kind == "paragraph" and any(l.startswith(("- ", "#")) for l in lines):
                errors.append(f"page {key} block {i}: {lang} mixes a list or heading with a paragraph")
            kinds.add((kind, len(lines)))
            if re.search(r"https?://|www\.|\.lk\b|\.com\b", text):
                errors.append(f"page {key} block {i}: {lang} has an address; pages carry no links (BR11)")
        if len(kinds) != 1:
            errors.append(f"page {key} block {i}: en, si and ta must be the same kind of block with the same number of lines")
if "about" not in PAGES or PAGES["about"]["group"] != "about":
    errors.append("the about page (key 'about', group 'about') is missing")

# ---------------------------------------------------------------- canned replies (K-L-04)
for key, reply in REPLIES.items():
    if not re.fullmatch(r"[a-z][a-z0-9_]{1,39}", key):
        errors.append(f"reply {key}: key must be lower-case letters, digits and underscores")
    if reply["rule"] is not None and reply["rule"] not in codes:
        errors.append(f"reply {key}: rule {reply['rule']} is not a rule code")
    elif reply["rule"] is not None and codes[reply["rule"]]["decision"] == "account":
        errors.append(f"reply {key}: rule {reply['rule']} is about accounts, not ads")
    check_text(f"reply {key}", *reply["text"], errors)
    for lang, text in zip(("en", "si", "ta"), reply["text"]):
        if len(text) < 10 or len(text) > 500:
            errors.append(f"reply {key}: {lang} must be 10 to 500 characters, as a note to the seller is")
        if re.search(r"https?://|www\.", text):
            errors.append(f"reply {key}: {lang} has an address (BR11)")

# MODERATION.md may only name codes that exist
mod = (ROOT / "MODERATION.md").read_text(encoding="utf-8") if (ROOT / "MODERATION.md").exists() else ""
for c in sorted(set(re.findall(r"\b[PGCDFAL]\d{2}\b", mod)) - set(codes)):
    errors.append(f"MODERATION.md names {c}, which is not a rule code")

for w in warnings:
    print("warning:", w)
for e in errors:
    print("ERROR:", e)
if errors:
    print(f"\n{len(errors)} error(s); nothing written.")
    sys.exit(1)

# ---------------------------------------------------------------- seed files
OUT.mkdir(exist_ok=True)
rule_rows = []
for r in RULES:
    f = r["fix"] or ("", "", "")
    rule_rows.append(dict(
        code=r["code"], group=r["group"], group_en=GROUPS[r["group"]][0], decision=r["decision"], severity=r["severity"],
        title_en=r["title"][0], title_si=r["title"][1], title_ta=r["title"][2],
        explanation_en=r["why"][0], explanation_si=r["why"][1], explanation_ta=r["why"][2],
        fix_hint_en=f[0], fix_hint_si=f[1], fix_hint_ta=f[2],
        applies_to="all" if r["applies"] == "all" else ",".join(r["applies"]), detect=r["detect"], appealable=r["appealable"],
        basis=r["basis"], note=r["note"]))
notice_rows = [dict(key=k, title_en=n["title"][0], title_si=n["title"][1], title_ta=n["title"][2],
                    short_en=n["short"][0], short_si=n["short"][1], short_ta=n["short"][2],
                    checklist_en=json.dumps([x[0] for x in n["checklist"]], ensure_ascii=False),
                    checklist_si=json.dumps([x[1] for x in n["checklist"]], ensure_ascii=False),
                    checklist_ta=json.dumps([x[2] for x in n["checklist"]], ensure_ascii=False), basis=n["basis"])
               for k, n in NOTICES.items()]
warning_rows = [dict(key=k, when=w["when"], shown_to=w["shown_to"], detect=w["detect"], text_en=w["text"][0], text_si=w["text"][1],
                    text_ta=w["text"][2]) for k, w in CHAT_WARNINGS.items()]
trigger_rows = [dict(warning=k, lang=lang, term=t, false_positives=w["false_positives"])
                for k, w in CHAT_WARNINGS.items() for lang in ("en", "latn", "si", "ta") for t in (w["terms"] or {}).get(lang, [])]
phrase_rows = [dict(warning=r["warning"], expect=r["expect"], lang=r["lang"], phrase=r["phrase"].strip(), source=r["source"])
               for r in CHAT_TEST_PHRASES]
term_rows = [dict(rule_code=code, lang=lang, term=t, false_positives=s["false_positives"])
             for code, s in SCREENING.items() for lang in ("en", "latn", "si", "ta") for t in s[lang]]
page_rows = [dict(key=k, group=pg["group"], position=i,
                  title_en=pg["title"][0], title_si=pg["title"][1], title_ta=pg["title"][2],
                  summary_en=pg["summary"][0], summary_si=pg["summary"][1], summary_ta=pg["summary"][2],
                  body_en="\n\n".join(b[0] for b in pg["body"]), body_si="\n\n".join(b[1] for b in pg["body"]),
                  body_ta="\n\n".join(b[2] for b in pg["body"]))
             for i, (k, pg) in enumerate(PAGES.items())]
reply_rows = [dict(key=k, rule_code=r["rule"] or "", position=i, text_en=r["text"][0], text_si=r["text"][1], text_ta=r["text"][2])
              for i, (k, r) in enumerate(REPLIES.items())]


def write_csv(name, rows):
    with open(OUT / name, "w", newline="", encoding="utf-8") as fh:
        w = csv.DictWriter(fh, fieldnames=list(rows[0].keys()))
        w.writeheader()
        w.writerows(rows)


write_csv("rule_codes.csv", rule_rows)
write_csv("safety_notices.csv", notice_rows)
write_csv("chat_warnings.csv", warning_rows)
write_csv("chat_triggers.csv", trigger_rows)
write_csv("screening_terms.csv", term_rows)
write_csv("pages.csv", page_rows)
write_csv("canned_replies.csv", reply_rows)
(OUT / "policy.json").write_text(json.dumps(dict(
    version=VERSION, generated=date.today().isoformat(),
    groups={k: dict(en=v[0], si=v[1], ta=v[2]) for k, v in GROUPS.items()},
    rules_page_intro=[dict(en=t[0], si=t[1], ta=t[2]) for t in PAGE_INTRO],
    rule_codes=rule_rows, safety_notices=notice_rows,
    chat_warnings=[dict(r, terms=[dict(lang=t["lang"], term=t["term"]) for t in trigger_rows if t["warning"] == r["key"]]) for r in warning_rows],
    chat_test_phrases=phrase_rows, screening_terms=term_rows,
    sanctions=[dict(level=a, effect=b) for a, b in SANCTIONS], appeals=APPEALS, pages=page_rows, canned_replies=reply_rows), ensure_ascii=False, indent=1), encoding="utf-8")

# ---------------------------------------------------------------- review workbook
book = make_workbook()
counts = {d: sum(1 for r in RULES if r["decision"] == d) for d in ("return", "remove", "account")}
book.text_sheet("Read me", [
    ("Marketeka — posting rules and safety texts, policy pack v1 (draft for review)", "h1"),
    (f"Version {VERSION}, built {date.today().isoformat()}. Backlog item K-0-14.", "body"),
    ("", "body"),
    ("What this is", "h2"),
    (f"{len(RULES)} rule codes ({counts['return']} that send an ad back to fix, {counts['remove']} that remove it, {counts['account']} about accounts and messages). "
     "Every moderation decision names one of these codes, and the seller sees its title, reason and what to do, in their language.", "body"),
    (f"Also: {len(NOTICES)} safety notices for ad pages and the safety centre, {len(CHAT_WARNINGS)} chat warnings, the strikes and appeals rules, "
     f"and {len(term_rows)} screening terms that hold an ad for a person to look at.", "body"),
    ("All Sinhala and Tamil text was written by an AI (Claude) and has not been checked by a native speaker. "
     "The legal points come from the blueprint's summaries; no lawyer has reviewed them (owner's decision D6).", "warn"),
    ("", "body"),
    ("Who reviews what", "h2"),
    ("Native Sinhala speaker and native Tamil speaker (Sri Lankan usage): the Sinhala and Tamil columns on Rule codes, Safety notices and Chat warnings. "
     "These are read by worried people on small phones: plain, short, polite words matter more than formal ones.", "body"),
    ("Native speakers, second pass: Screening terms — words people really use for these items, and ordinary words the list would catch by mistake.", "body"),
    ("Native speakers, the chat warnings' test (K-4-06): see 'Chat warnings: the precision test' below.", "body"),
    ("Owner: Open questions, Strikes & appeals, and the 'Product review' column on Rule codes (is each rule right, too strict or too loose?).", "body"),
    ("", "body"),
    ("How to review", "h2"),
    ("Only the light-yellow columns are for you. Choose OK, Change or Unsure; if Change, write your wording in the 'correction' column. "
     "Do not edit white columns, add rows or rename sheets: the file is read back automatically.", "body"),
    ("", "body"),
    ("Chat warnings: the precision test (K-4-06)", "h2"),
    ("A warning appears under a chat message when the message contains one of its trigger words. The test checks two things: every message "
     "that should warn does, and no ordinary message does. It is only as good as its phrases, so they must be written the way people really "
     "write to sellers and buyers in Sri Lanka, not translated from English.", "body"),
    ("1. Chat test phrases: for each phrase, say whether it sounds like a real message (OK, Change with your wording in 'Better phrase', Remove, Unsure). "
     "'Written by' says whether a native speaker or Claude wrote it.", "body"),
    ("2. New chat phrases: add your own, one per row. Expect 'warn' with the warning it should set off (a buyer asked for an advance, a seller sent "
     "a 'slip', someone asks for a code), or 'harmless' for ordinary messages that use the same words for something else (an A/L 'advance' book, "
     "a service 'receipt', a 'booking' to view a house). Write in Sinhala, Tamil, English, and Sinhala or Tamil typed in English letters, "
     "with the spellings people really use. Aim for at least ten of each kind in each language.", "body"),
    ("3. Chat trigger words: words to add or remove for each warning and language, one per line or separated by commas.", "body"),
    ("When the file comes back, `python -X utf8 read_review.py <file>` lists every change, and with --apply writes them into the pack. "
     "The build and the API's precision test then show which phrases still fail, and the words are changed until all pass.", "body"),
    ("", "body"),
    ("Example of a reviewed row (Chat warnings)", "h2"),
    ("code_request | English: Never share your one-time code (OTP)… | Sinhala review: OK | Tamil review: Change | "
     "Tamil correction: (your wording) | Comment: Example only — shows where a correction goes.", "body"),
])
QUESTIONS = [
    "No lawyer has reviewed the prohibited list (D6). Points not verified at all: which wildlife is protected (P04), gambling law (P14), "
    "which medical devices need NMRA registration (G02). Marketeka's own choices beyond the law: air guns and imitations (P01), e-cigarettes (P02), "
    "online accounts (P10), jammers and hidden cameras (P12).",
    "Medicines (P03): this draft blocks all medicines, Western and Ayurvedic. Alternative: allow registered Ayurvedic and herbal products in Home & Garden.",
    "Loans and investments (P08): blocked for everyone at launch, including licensed finance and leasing companies, because licences cannot be checked yet. "
    "Revisit with business verification in R2.",
    "Animals (G01): minimum age 8 weeks. Is that right for Sri Lanka, and for farm animals?",
    "Strikes: 3 strikes in 180 days = no new ads for 7 days; 5 = 30 days and ads paused; 6th = review for a ban. Too strict or too soft?",
    "Appeals: 14 days to appeal; decision within 2 working days. This depends on who moderates (D4 is still open).",
    "Rooms: 'Women only' / 'Men only' is allowed, while excluding people by race, ethnicity, religion or caste is not (C08). Agree?",
    "Show every rule on the public rules page, including scam and account rules (F, A)? This draft says yes: the codes are meant to be public.",
    "The vehicle notice says 'registration book (CR)'. Is 'CR' understood by Tamil- and Sinhala-speaking buyers alike?",
    "Screening terms only hold an ad for review and never reject it. In the closed beta, measure how many ordinary ads they hold and prune the list.",
    "Chat warnings: is a warning on a false alarm (an 'advance' for a rent, a 'receipt' for a service history) worse than a scam it misses? "
    "This draft warns on both, because a warning only warns: it never holds or changes a message.",
]
book.sheet("Open questions", [("#", lambda q: q[0], 5, "text"), ("Question", lambda q: q[1], 110, "text"), ("Decision", None, 40, "input")],
           list(enumerate(QUESTIONS, 1)))

book.sheet("Rule codes",
           [("Code", "code", 6, "text"), ("Group", "group_en", 14, "text"), ("Decision", "decision", 9, "text"), ("Severity", "severity", 8, "text"),
            ("Title (English)", "title_en", 22, "text"), ("Reason (English)", "explanation_en", 44, "text"), ("How to fix (English)", "fix_hint_en", 34, "text"),
            ("Title (Sinhala)", "title_si", 24, "si"), ("Reason (Sinhala)", "explanation_si", 48, "si"), ("How to fix (Sinhala)", "fix_hint_si", 38, "si"),
            ("Sinhala review", None, 10, "input"), ("Sinhala correction", None, 34, "input"),
            ("Title (Tamil)", "title_ta", 26, "ta"), ("Reason (Tamil)", "explanation_ta", 52, "ta"), ("How to fix (Tamil)", "fix_hint_ta", 40, "ta"),
            ("Tamil review", None, 10, "input"), ("Tamil correction", None, 34, "input"),
            ("Product review", None, 10, "input"), ("Comment", None, 30, "input"),
            ("Applies to", "applies_to", 16, "text"), ("Usually found by", "detect", 10, "text"),
            ("Appeal", lambda r: "yes" if r["appealable"] else "no", 8, "text"), ("Basis", "basis", 50, "text"), ("Note", "note", 40, "text")],
           rule_rows, freeze="B2", lists={"Product review": '"OK,Too strict,Too loose,Change,Unsure"'})

notice_items = []
for k, n in NOTICES.items():
    notice_items.append(dict(key=k, part="title", en=n["title"][0], si=n["title"][1], ta=n["title"][2], basis=""))
    notice_items.append(dict(key=k, part="box on the ad page", en=n["short"][0], si=n["short"][1], ta=n["short"][2], basis=n["basis"]))
    for i, x in enumerate(n["checklist"], 1):
        notice_items.append(dict(key=k, part=f"checklist {i}", en=x[0], si=x[1], ta=x[2], basis=""))
book.sheet("Safety notices",
           [("Key", "key", 12, "text"), ("Part", "part", 14, "text"), ("English", "en", 50, "text"), ("Sinhala", "si", 54, "si"),
            ("Tamil", "ta", 58, "ta"), *lang_review_columns(), ("Basis", "basis", 40, "text")], notice_items, freeze="C2")
book.sheet("Chat warnings",
           [("Key", "key", 14, "text"), ("Shown when", "when", 34, "text"), ("Shown to", "shown_to", 10, "text"), ("English", "text_en", 50, "text"),
            ("Sinhala", "text_si", 54, "si"), ("Tamil", "text_ta", 58, "ta"), *lang_review_columns()], warning_rows, freeze="C2")
# K-4-06: native speakers write the precision test's phrases and change the trigger words here;
# read_review.py reads these three sheets back into src/chat_terms.csv and src/chat_phrases.csv.
LANG_NAMES = dict(en="English", latn="Romanised", si="Sinhala", ta="Tamil")
trigger_lists = [dict(warning=k, lang=lang, words=", ".join(w["terms"][lang]), false_positives=w["false_positives"])
                 for k, w in CHAT_WARNINGS.items() if w["terms"] for lang in LANGS]
book.sheet("Chat trigger words",
           [("Warning", "warning", 16, "text"), ("Language", "lang", 9, "text"),
            ("Words now", "words", 60, "text"), ("Ordinary messages they would catch", "false_positives", 36, "flags"),
            ("Words to add", None, 30, "input"), ("Words to remove", None, 26, "input"), ("Comment", None, 26, "input")],
           trigger_lists, freeze="C2")
book.sheet("Chat test phrases",
           [("Warning", "warning", 16, "text"), ("Expect", "expect", 10, "text"), ("Language", "lang", 9, "text"), ("Phrase", "phrase", 60, "text"),
            ("Written by", "source", 10, "text"), ("Phrase review", None, 12, "input"), ("Better phrase", None, 40, "input"), ("Comment", None, 26, "input")],
           phrase_rows, freeze="D2", lists={"Phrase review": '"OK,Change,Remove,Unsure"'})
term_warnings = [k for k, w in CHAT_WARNINGS.items() if w["detect"] == "terms"]
book.sheet("New chat phrases",
           [("Expect", None, 12, "input"), ("Warning", None, 18, "input"), ("Language", None, 11, "input"),
            ("Phrase", None, 70, "input"), ("Comment", None, 30, "input")],
           [{} for _ in range(120)], freeze="A2",
           lists={"Expect": '"warn,harmless"', "Warning": '"' + ",".join(term_warnings) + '"', "Language": '"en,latn,si,ta"'})
book.sheet("Screening terms",
           [("Code", lambda s: s[0], 6, "text"), ("Rule", lambda s: codes[s[0]]["title"][0], 24, "text"),
            ("English", lambda s: ", ".join(s[1]["en"]), 40, "text"), ("Romanised", lambda s: ", ".join(s[1]["latn"]), 18, "text"),
            ("Sinhala", lambda s: ", ".join(s[1]["si"]), 30, "si"), ("Tamil", lambda s: ", ".join(s[1]["ta"]), 32, "ta"),
            ("Ordinary uses it would catch", lambda s: s[1]["false_positives"], 44, "flags"),
            ("Words to add", None, 30, "input"), ("Words to remove", None, 26, "input"), ("Comment", None, 26, "input")],
           list(SCREENING.items()), freeze="C2")
book.sheet("Strikes & appeals",
           [("Kind", lambda x: x[0], 12, "text"), ("Level", lambda x: x[1], 22, "text"), ("Rule", lambda x: x[2], 90, "text"),
            ("Product review", None, 12, "input"), ("Comment", None, 34, "input")],
           [("strikes", a, b) for a, b in SANCTIONS] + [("appeals", f"{i}", t) for i, t in enumerate(APPEALS, 1)],
           freeze="B2", lists={"Product review": '"OK,Change,Unsure"'})
page_items = []
for k, pg in PAGES.items():
    page_items.append(dict(key=k, part="title", en=pg["title"][0], si=pg["title"][1], ta=pg["title"][2]))
    page_items.append(dict(key=k, part="summary", en=pg["summary"][0], si=pg["summary"][1], ta=pg["summary"][2]))
    for i, b in enumerate(pg["body"], 1):
        page_items.append(dict(key=k, part=f"block {i}", en=b[0], si=b[1], ta=b[2]))
book.sheet("Help pages",
           [("Page", "key", 12, "text"), ("Part", "part", 10, "text"), ("English", "en", 50, "text"), ("Sinhala", "si", 54, "si"),
            ("Tamil", "ta", 58, "ta"), *lang_review_columns()], page_items, freeze="C2")
book.sheet("Canned replies",
           [("Key", "key", 16, "text"), ("Rule", "rule_code", 6, "text"), ("English", "text_en", 50, "text"), ("Sinhala", "text_si", 54, "si"),
            ("Tamil", "text_ta", 58, "ta"), *lang_review_columns()], reply_rows, freeze="C2")
page = [("Rules page — introduction", "h1")]
for t in PAGE_INTRO:
    page += [(t[0], "body"), (t[1], "si"), (t[2], "ta"), ("", "body")]
book.text_sheet("Rules page intro", page)

path = ROOT / "Marketeka-policy-v1-review.xlsx"
book.save(path)
print(f"ok: {len(RULES)} rule codes ({counts}), {len(NOTICES)} safety notices, {len(CHAT_WARNINGS)} chat warnings "
      f"({len(trigger_rows)} trigger words, {len(phrase_rows)} test phrases), "
      f"{len(term_rows)} screening terms, {len(PAGES)} pages, {len(REPLIES)} canned replies; {len(warnings)} warning(s)")
print(f"wrote {OUT}/*.csv, policy.json, {path.name}")
