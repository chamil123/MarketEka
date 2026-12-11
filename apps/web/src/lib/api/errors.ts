import type { components } from "./schema";

/** The body of every API failure (see the ApiError schema in apps/api/openapi.json). */
export type ApiError = components["schemas"]["ApiError"]["error"];

export function isApiError(value: unknown): value is { error: ApiError } {
  if (typeof value !== "object" || value === null || !("error" in value)) return false;
  const error = (value as { error: unknown }).error;
  return (
    typeof error === "object" &&
    error !== null &&
    typeof (error as ApiError).code === "string" &&
    typeof (error as ApiError).message === "string"
  );
}

/** An API failure, read for a form: what went wrong, which field to show it on, and how long to wait. */
export type Failure = {
  code: string;
  message: string;
  /** The first field the API named, when it is one of `fields`. */
  field?: string;
  /** Seconds to wait (too_many_requests). */
  retryAfter?: number;
};

/**
 * Reads a failed response for a form. The API writes its messages in the request's language,
 * so they are shown as they are; `fallback` (from the dictionary) covers bodies that are not
 * ApiError, such as a proxy's error page.
 */
export function describeFailure(body: unknown, fallback: string, fields: readonly string[] = []): Failure {
  if (!isApiError(body)) return { code: "unknown", message: fallback };

  const { code, message, fields: messages, retry_after } = body.error;
  const field = fields.find((name) => messages?.[name]?.[0]);

  return {
    code,
    message: field ? (messages?.[field]?.[0] ?? message) : message,
    field,
    retryAfter: typeof retry_after === "number" ? retry_after : undefined,
  };
}
