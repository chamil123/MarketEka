"""Sinhala and Tamil to Latin letters, for generating romanised place-name
aliases. Python port of spikes/search/lib/normalize.mjs (the romanised key the
search spike tested); keep the two in step."""
import re
import unicodedata

SI_VOWELS = {"අ": "a", "ආ": "aa", "ඇ": "ae", "ඈ": "aee", "ඉ": "i", "ඊ": "ii", "උ": "u", "ඌ": "uu", "ඍ": "ru",
             "එ": "e", "ඒ": "ee", "ඓ": "ai", "ඔ": "o", "ඕ": "oo", "ඖ": "au"}
SI_CONS = {"ක": "k", "ඛ": "kh", "ග": "g", "ඝ": "gh", "ඞ": "ng", "ඟ": "ng", "ච": "ch", "ඡ": "ch", "ජ": "j", "ඣ": "jh",
           "ඤ": "ny", "ඥ": "gn", "ඦ": "nj", "ට": "t", "ඨ": "th", "ඩ": "d", "ඪ": "dh", "ණ": "n", "ඬ": "nd",
           "ත": "th", "ථ": "th", "ද": "d", "ධ": "dh", "න": "n", "ඳ": "nd", "ප": "p", "ඵ": "ph", "බ": "b", "භ": "bh",
           "ම": "m", "ඹ": "mb", "ය": "y", "ර": "r", "ල": "l", "ව": "w", "ශ": "sh", "ෂ": "sh", "ස": "s", "හ": "h",
           "ළ": "l", "ෆ": "f"}
SI_SIGNS = {"ා": "aa", "ැ": "ae", "ෑ": "aee", "ි": "i", "ී": "ii", "ු": "u", "ූ": "uu", "ෘ": "ru",
            "ෙ": "e", "ේ": "ee", "ෛ": "ai", "ො": "o", "ෝ": "oo", "ෞ": "au"}
SI_OTHER = {"ං": "n", "ඃ": "h"}
TA_VOWELS = {"அ": "a", "ஆ": "aa", "இ": "i", "ஈ": "ii", "உ": "u", "ஊ": "uu", "எ": "e", "ஏ": "ee", "ஐ": "ai",
             "ஒ": "o", "ஓ": "oo", "ஔ": "au"}
TA_CONS = {"க": "k", "ங": "ng", "ச": "s", "ஞ": "nj", "ட": "t", "ண": "n", "த": "th", "ந": "n", "ப": "p", "ம": "m",
           "ய": "y", "ர": "r", "ல": "l", "வ": "v", "ழ": "zh", "ள": "l", "ற": "r", "ன": "n", "ஜ": "j", "ஷ": "sh",
           "ஸ": "s", "ஹ": "h"}
TA_SIGNS = {"ா": "aa", "ி": "i", "ீ": "ii", "ு": "u", "ூ": "uu", "ெ": "e", "ே": "ee", "ை": "ai", "ொ": "o", "ோ": "oo", "ௌ": "au"}
VIRAMA = "්"
TA_VIRAMA = "்"


def _romanise(s, vowels, cons, signs, virama, other):
    out, i = [], 0
    while i < len(s):
        ch = s[i]
        nxt = s[i + 1] if i + 1 < len(s) else ""
        if ch in cons:
            out.append(cons[ch])
            if nxt == virama:
                i += 1
            elif nxt in signs:
                out.append(signs[nxt])
                i += 1
            else:
                out.append("a")
        elif ch in vowels:
            out.append(vowels[ch])
        elif other and ch in other:
            out.append(other[ch])
        else:
            out.append(ch)
        i += 1
    return "".join(out)


def romanise(s):
    t = unicodedata.normalize("NFC", s)
    t = re.sub("[​-‍﻿]", "", t)
    t = _romanise(t, SI_VOWELS, SI_CONS, SI_SIGNS, VIRAMA, SI_OTHER)
    t = _romanise(t, TA_VOWELS, TA_CONS, TA_SIGNS, TA_VIRAMA, None)
    return re.sub(r"[඀-෿஀-௿]", "", t)


def fold(s):
    """Same folding as foldLatin() in the search spike."""
    s = s.lower()
    for a, b in (("wh", "w"), ("w", "v"), ("th", "t"), ("dh", "d"), ("sh", "s"), ("kh", "k"), ("gh", "g"),
                 ("bh", "b"), ("ph", "f"), ("zh", "l"), ("ae", "a")):
        s = s.replace(a, b)
    s = re.sub(r"([a-z])\1+", r"\1", s)
    return re.sub(r"[^a-z0-9]+", " ", s).strip()


def readable(s):
    """A romanised form fit to show a reviewer: long vowels kept as double letters."""
    r = romanise(s).lower()
    return " ".join(re.sub(r"[^a-z0-9 ]", " ", r).split())
