"use client";

import createClient, { type Middleware } from "openapi-fetch";
import type { Locale } from "./locale";
import type { paths } from "./schema";

const base = (process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000").replace(/\/$/, "");

/**
 * Laravel's CSRF protection for cookie sessions: before the first write, GET /sanctum/csrf-cookie;
 * on every write, send the XSRF-TOKEN cookie's value back as the X-XSRF-TOKEN header.
 */
const csrf: Middleware = {
  async onRequest({ request }) {
    if (request.method === "GET" || request.method === "HEAD") return request;

    let token = readCookie("XSRF-TOKEN");
    if (!token) {
      await fetch(`${base}/sanctum/csrf-cookie`, { credentials: "include" });
      token = readCookie("XSRF-TOKEN");
    }
    if (token) request.headers.set("X-XSRF-TOKEN", token);
    return request;
  },
};

/** API client for Client Components (chat, saving an ad): uses the visitor's session cookie. */
export function browserApi(locale: Locale) {
  const client = createClient<paths>({
    baseUrl: `${base}/api/v1`,
    credentials: "include",
    headers: { Accept: "application/json", "X-Locale": locale },
  });
  client.use(csrf);
  return client;
}

function readCookie(name: string): string | null {
  const match = document.cookie.split("; ").find((part) => part.startsWith(`${name}=`));
  return match ? decodeURIComponent(match.slice(name.length + 1)) : null;
}
