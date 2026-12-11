/**
 * The same Unicode policy as the API (App\Shared\I18n\Text), for checking text in forms before it
 * is sent: NFC; invisible characters removed; the zero-width joiner kept only after the Sinhala
 * virama; spaces tidied. Lengths count grapheme clusters, and a cut never splits a Sinhala conjunct.
 */
const INVISIBLE = /[​‌⁠﻿­‎‏‪-‮⁦-⁩]/gu;
const STRAY_JOINER = /(?<!්)‍/gu;
const ODD_SPACES = /[   -   　\t]/gu;

export function normalizeText(text: string, singleLine = false): string {
  let t = text.normalize("NFC").replace(INVISIBLE, "").replace(STRAY_JOINER, "").replace(ODD_SPACES, " ");
  t = t.replace(/\r\n?/g, "\n");
  t = singleLine ? t.replace(/\n/g, " ") : t.replace(/ *\n */g, "\n").replace(/\n{3,}/g, "\n\n");
  return t.replace(/ {2,}/g, " ").trim();
}

const segmenter = new Intl.Segmenter(undefined, { granularity: "grapheme" });

function graphemes(text: string): string[] {
  return Array.from(segmenter.segment(text), (s) => s.segment);
}

/** Length as the API counts it (grapheme clusters). */
export function textLength(text: string): number {
  return graphemes(text).length;
}

export function truncateText(text: string, max: number, ellipsis = "…"): string {
  const parts = graphemes(text);
  if (parts.length <= max) return text;

  const kept = parts.slice(0, Math.max(0, max - graphemes(ellipsis).length));
  // ICU splits ශ්‍රී into ශ්‍ + රී; never end on ් + joiner (half a conjunct)
  while (kept.length > 0 && kept[kept.length - 1].endsWith("්‍")) kept.pop();
  return kept.join("").trimEnd() + ellipsis;
}

/**
 * The language a member's text is written in, as the API decides it (Text::script): the script
 * of at least 80% of its letters, Sinhala (si), Tamil (ta) or Latin (en); undefined when mixed or
 * without letters. For the `lang` of a message the API has not stored yet (K-4-02).
 */
export function textLang(text: string): "si" | "ta" | "en" | undefined {
  const counts = {
    si: text.match(/[඀-෿]/gu)?.length ?? 0,
    ta: text.match(/[஀-௿]/gu)?.length ?? 0,
    en: text.match(/[A-Za-z]/g)?.length ?? 0,
  };
  const total = counts.si + counts.ta + counts.en;
  if (total === 0) return undefined;
  const top = (Object.keys(counts) as (keyof typeof counts)[]).reduce((a, b) => (counts[b] > counts[a] ? b : a));
  return counts[top] / total >= 0.8 ? top : undefined;
}
