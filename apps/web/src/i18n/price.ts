import { normalizeText } from "./text";

/**
 * Reads a price as people type it, the same way as the API (App\Shared\Money\PriceParser), so the
 * form can show "= Rs. 4,850,000" while the seller types "48.5 lakhs". The API reads it again when
 * the ad is saved; this is only the preview. Returns whole rupees, or null when the text is not
 * one clear price. Keep the words and the tests in step with the PHP version.
 */
const MULTIPLIERS: Array<[number, string[]]> = [
  [1_000, ["k", "thousand", "දහස", "දහසක්", "ஆயிரம்"]],
  [100_000, ["lakh", "lakhs", "lac", "lacs", "laks", "lak", "ලක්ෂ", "ලක්ෂය", "ලක්ෂයක්", "லட்சம்", "இலட்சம்", "லட்சம"]],
  [1_000_000, ["m", "mn", "mil", "million", "millions", "මිලියන", "මිලියනය", "மில்லியன்"]],
  [10_000_000, ["cr", "crore", "crores", "koti", "kotiya", "කෝටි", "කෝටිය", "கோடி"]],
];

const CURRENCY_WORDS = /(?<![\p{L}\p{N}])(?:rs|lkr|rupees?)(?![\p{L}\p{N}])\.?|රු\.?|රුපියල්|ரூ\.?|ரூபாய்/gu;
const NUMBER = /\d[\d,]*(?:\.\d+)?/gu;

export function parsePrice(input: string): number | null {
  let text = normalizeText(input, true).toLowerCase();
  text = text.replace(CURRENCY_WORDS, " ");
  // "48.5lakhs", "4.85mn": split a number from a word glued to it
  text = text.replace(/(\d)(\p{L})/gu, "$1 $2");

  const numbers = text.match(NUMBER) ?? [];
  if (numbers.length !== 1) return null;

  const number = Number(numbers[0].replace(/,/g, ""));
  const rest = text.replace(NUMBER, " ").trim();

  let multiplier = 1;
  let found = 0;
  for (const raw of rest.split(/[\s/-]+/u).filter(Boolean)) {
    const word = raw.replace(/\.+$/u, "");
    const factor = MULTIPLIERS.find(([, words]) => words.includes(word))?.[0];
    if (factor === undefined) {
      if (word !== "" && /\p{L}/u.test(word)) return null; // an unknown word: not clearly a price
      continue;
    }
    multiplier = factor;
    found++;
  }
  if (found > 1 || !Number.isFinite(number)) return null;

  // Round half up to whole rupees, working in cents to avoid floating-point surprises.
  const cents = Math.round(number * multiplier * 100);
  const rupees = Math.floor((cents + 50) / 100);

  return Number.isSafeInteger(rupees) ? rupees : null;
}
