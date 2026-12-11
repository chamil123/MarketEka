/** The Laravel API's address for server-side calls (API_URL), without a trailing slash. */
export function apiUrl(): string {
  const url = process.env.API_URL;
  if (!url) throw new Error("API_URL is not set (see apps/web/.env.example)");
  return url.replace(/\/$/, "");
}
