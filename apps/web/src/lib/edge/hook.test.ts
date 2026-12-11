import { createHmac } from "node:crypto";
import { describe, expect, it } from "vitest";
import { parseHook, verifyHook } from "./hook";

const SECRET = "test-hook-secret";
const sign = (body: string, timestamp: number, secret = SECRET) => `sha256=${createHmac("sha256", secret).update(`${timestamp}.${body}`).digest("hex")}`;

describe("the API's call when ads change (K-3-18)", () => {
  const body = JSON.stringify({ event: "ads.changed", ads: [{ id: "01JD6S1E7Y0000000000000001", slug: "toyota-axio-2017" }] });
  const now = 1_764_547_200;

  it("accepts a call signed with the shared secret, within five minutes", () => {
    expect(verifyHook(body, String(now), sign(body, now), SECRET, now)).toBe(true);
    expect(verifyHook(body, String(now - 299), sign(body, now - 299), SECRET, now)).toBe(true);
  });

  it("refuses another secret, a changed body, an old call, and a call without its headers", () => {
    expect(verifyHook(body, String(now), sign(body, now, "another"), SECRET, now)).toBe(false);
    expect(verifyHook(body.replace("toyota", "honda"), String(now), sign(body, now), SECRET, now)).toBe(false);
    expect(verifyHook(body, String(now - 301), sign(body, now - 301), SECRET, now)).toBe(false);
    expect(verifyHook(body, null, sign(body, now), SECRET, now)).toBe(false);
    expect(verifyHook(body, String(now), null, SECRET, now)).toBe(false);
    expect(verifyHook(body, String(now), "md5=abc", SECRET, now)).toBe(false);
  });

  it("reads ads with an id and a slug, and nothing else", () => {
    expect(parseHook(body)).toEqual({ event: "ads.changed", ads: [{ id: "01JD6S1E7Y0000000000000001", slug: "toyota-axio-2017" }], sellers: [] });
    expect(parseHook("not json")).toBeNull();
    expect(parseHook(JSON.stringify({ event: "other", ads: [] }))).toBeNull();
    expect(parseHook(JSON.stringify({ event: "ads.changed", ads: [{ id: "../../etc", slug: "x" }] }))).toBeNull();
  });

  it("reads the ads' sellers too, whose profiles list them (K-2-13)", () => {
    const ads = [{ id: "01JD6S1E7Y0000000000000001", slug: "x" }];
    expect(parseHook(JSON.stringify({ event: "ads.changed", ads, sellers: ["01JD6S1E7Y0000000000000009"] }))?.sellers).toEqual(["01JD6S1E7Y0000000000000009"]);
    expect(parseHook(JSON.stringify({ event: "ads.changed", ads, sellers: ["../x"] }))).toBeNull();
    expect(parseHook(JSON.stringify({ event: "ads.changed", ads, sellers: "01JD6S1E7Y0000000000000009" }))).toBeNull();
  });
});
