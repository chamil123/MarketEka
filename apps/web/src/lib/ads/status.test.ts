import { beforeEach, describe, expect, it } from "vitest";
import { adPageStatus, forgetAdStatuses } from "./status";

function answering(statuses: number[]) {
  const calls: string[] = [];
  const fetcher = (async (url: string) => {
    calls.push(url);
    const status = statuses.shift() ?? 200;
    return new Response(null, { status });
  }) as unknown as typeof fetch;
  return { calls, fetcher };
}

describe("an ad page's HTTP status (K-3-17)", () => {
  beforeEach(() => forgetAdStatuses());

  it("asks the API, and gives 410 for gone, 404 for not on the site, 200 otherwise", async () => {
    const api = answering([410, 404, 200]);
    const options = { apiUrl: "http://api.test/", fetcher: api.fetcher };

    expect(await adPageStatus("01JD6S1E7Y0000000000000001", options)).toBe(410);
    expect(await adPageStatus("01JD6S1E7Y0000000000000002", options)).toBe(404);
    expect(await adPageStatus("01JD6S1E7Y0000000000000003", options)).toBe(200);
    expect(api.calls[0]).toBe("http://api.test/api/v1/ads/01JD6S1E7Y0000000000000001/state");
  });

  it("remembers an answer for a minute", async () => {
    const api = answering([410, 200]);
    let clock = 1_000_000;
    const options = { apiUrl: "http://api.test", fetcher: api.fetcher, now: () => clock };

    expect(await adPageStatus("01JD6S1E7Y0000000000000001", options)).toBe(410);
    clock += 59_000;
    expect(await adPageStatus("01JD6S1E7Y0000000000000001", options)).toBe(410);
    expect(api.calls).toHaveLength(1);
    clock += 2_000;
    expect(await adPageStatus("01JD6S1E7Y0000000000000001", options)).toBe(200);
    expect(api.calls).toHaveLength(2);
  });

  it("leaves the page as it is when the API does not answer, or answers something else", async () => {
    const failing = (async () => {
      throw new Error("down");
    }) as unknown as typeof fetch;
    expect(await adPageStatus("01JD6S1E7Y0000000000000001", { apiUrl: "http://api.test", fetcher: failing })).toBeNull();
    expect(await adPageStatus("01JD6S1E7Y0000000000000002", { apiUrl: "http://api.test", fetcher: answering([503]).fetcher })).toBeNull();
  });
});
