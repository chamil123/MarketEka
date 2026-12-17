import { afterEach, describe, expect, it, vi } from "vitest";
import { apiPatience, patience } from "./patience";

type OnRequest = NonNullable<typeof patience.onRequest>;

// The middleware only reads the request: the rest of what openapi-fetch hands it is not needed.
const through = (request: Request) => patience.onRequest?.({ request } as Parameters<OnRequest>[0]);

// A slow development PC: the website waits longer for the API than each call's own 3 to 5 seconds.
describe("the wait for a slow API (API_TIMEOUT_MS)", () => {
  afterEach(() => {
    vi.unstubAllEnvs();
  });

  it("is off unless it is a number of milliseconds above zero", () => {
    for (const value of ["", "0", "-5", "soon"]) {
      vi.stubEnv("API_TIMEOUT_MS", value);
      expect(apiPatience()).toBeNull();
    }

    vi.stubEnv("API_TIMEOUT_MS", "20000");
    expect(apiPatience()).toBe(20000);
  });

  it("leaves a call with its own limit when it is off", () => {
    vi.stubEnv("API_TIMEOUT_MS", "");

    expect(through(new Request("http://api.test/api/v1/search", { signal: AbortSignal.timeout(4000) }))).toBeUndefined();
  });

  it("replaces a call's own limit with the longer wait when it is set", () => {
    vi.stubEnv("API_TIMEOUT_MS", "20000");
    const own = new AbortController();
    const request = new Request("http://api.test/api/v1/search?sort=newest", { headers: { "X-Locale": "si" }, signal: own.signal });

    const waiting = through(request);
    // The call's own limit runs out: the request that is sent goes on waiting.
    own.abort();

    expect(waiting).toBeInstanceOf(Request);
    expect((waiting as Request).url).toBe("http://api.test/api/v1/search?sort=newest");
    expect((waiting as Request).headers.get("X-Locale")).toBe("si");
    expect(request.signal.aborted).toBe(true);
    expect((waiting as Request).signal.aborted).toBe(false);
  });
});
