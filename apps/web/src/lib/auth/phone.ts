/**
 * Sri Lankan mobile numbers, read the same way as the API (App\Modules\Identity\Contracts\PhoneNumber):
 * spaces, dashes, dots and brackets are ignored; +94, 0094, 94 or 0 before 70-78 and seven digits.
 * The API checks again; this only lets the form say "not a mobile number" without a round trip.
 */
const MOBILE = /^(?:\+94|0094|94|0)(7[0-8]\d{7})$/;

export type Mobile = {
  /** +94771234567, as the API stores it. */
  e164: string;
  /** 077 123 4567, as people write it. */
  national: string;
};

export function parseMobile(typed: string): Mobile | null {
  const compact = typed.normalize("NFKC").replace(/[\s\-().]/g, "");
  const match = MOBILE.exec(compact);
  if (!match) return null;

  const local = `0${match[1]}`;
  return { e164: `+94${match[1]}`, national: `${local.slice(0, 3)} ${local.slice(3, 6)} ${local.slice(6)}` };
}

/** What may be typed into the code field: digits only, at most `length` of them ("482 913" -> "482913"). */
export function codeDigits(typed: string, length = 6): string {
  return typed.normalize("NFKC").replace(/\D/g, "").slice(0, length);
}
