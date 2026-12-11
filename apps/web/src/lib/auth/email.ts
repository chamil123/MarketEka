/**
 * Email addresses, read as the API reads them (App\Modules\Identity\Contracts\EmailAddress, K-1-12):
 * trimmed and lower-cased, one @, a domain with a dot, no IP address, at most 190 characters.
 * The API checks again; this only lets the form say "not an email address" without a round trip.
 */
const MAX = 190;

export function parseEmail(typed: string): string | null {
  const address = typed.normalize("NFKC").trim().toLowerCase();
  if (address === "" || address.length > MAX) return null;

  const match = /^[^\s@]+@([^\s@]+)$/.exec(address);
  if (!match) return null;

  const domain = match[1];
  if (!domain.includes(".") || domain.startsWith("[") || domain.startsWith(".") || domain.endsWith(".") || domain.includes("..")) return null;

  return address;
}
