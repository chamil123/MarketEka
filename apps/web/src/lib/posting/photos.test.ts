import { describe, expect, it, vi } from "vitest";
import { coverOf, fitWithin, mergePhotos, moveItem, type Photo, type PhotoCalls, photoProgress, retryDelay, sendPhoto } from "./photos";

const photo = (id: string, status: Photo["status"] = "ready"): Photo => ({
  id,
  status,
  position: 0,
  width: status === "ready" ? 800 : null,
  height: status === "ready" ? 600 : null,
  url: status === "ready" ? `https://api.test/media/photos/${id}/full?signature=x` : null,
  thumb_url: status === "ready" ? `https://api.test/media/photos/${id}/thumb?signature=x` : null,
  rejection: status === "rejected" ? "This file is not a photo." : null,
  advice: [],
});

const json = (status: number, body: unknown, headers: Record<string, string> = {}) =>
  new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json", ...headers } });

const started = { photo: photo("p1", "waiting"), upload: { url: "https://api.test/api/v1/media/uploads/p1?signature=s", method: "PUT", headers: { "Content-Type": "image/jpeg" }, expires_at: "2026-11-28T10:10:00Z" } };

function calls(over: Partial<PhotoCalls> = {}): PhotoCalls {
  return {
    start: vi.fn(async () => ({ data: { data: started }, response: json(201, {}) })),
    put: vi.fn(async () => new Response(null, { status: 204 })),
    uploaded: vi.fn(async () => ({ data: { data: photo("p1") }, response: json(200, {}) })),
    ...over,
  };
}

const text = { unknown: "Something went wrong.", notPhoto: "This file is not a photo." };
const jpeg = new Blob([new Uint8Array([0xff, 0xd8, 0xff, 0xe0])], { type: "image/jpeg" });

describe("sending a photo (K-2-05)", () => {
  it("asks for an upload URL, PUTs the file there without cookies, then confirms", async () => {
    const api = calls();
    const result = await sendPhoto(api, jpeg, text);

    expect(result).toEqual({ status: "done", photo: photo("p1") });
    expect(api.start).toHaveBeenCalledWith({ content_type: "image/jpeg", bytes: 4 });
    expect(api.put).toHaveBeenCalledWith(started.upload.url, { method: "PUT", headers: { "Content-Type": "image/jpeg" }, body: jpeg, credentials: "omit" });
    expect(api.uploaded).toHaveBeenCalledWith("p1");
  });

  it("tries again when the signal drops, the server is busy, or the URL has expired", async () => {
    expect(await sendPhoto(calls({ put: vi.fn(async () => Promise.reject(new TypeError("Failed to fetch"))) }), jpeg, text)).toEqual({ status: "retry" });
    expect(await sendPhoto(calls({ put: vi.fn(async () => new Response(null, { status: 503 })) }), jpeg, text)).toEqual({ status: "retry" });
    expect(await sendPhoto(calls({ put: vi.fn(async () => new Response(null, { status: 403 })) }), jpeg, text)).toEqual({ status: "retry" });
    expect(await sendPhoto(calls({ uploaded: vi.fn(async () => ({ error: {}, response: json(409, {}) })) }), jpeg, text)).toEqual({ status: "retry" });
    expect(await sendPhoto(calls({ start: vi.fn(async () => ({ error: {}, response: json(429, {}, { "Retry-After": "30" }) })) }), jpeg, text)).toEqual({
      status: "retry",
      after: 30_000,
    });
  });

  it("stops on a refusal, with the API's message in the page's language", async () => {
    const full = { error: { code: "photos_full", message: "මෙම දැන්වීමට තිබිය හැකි උපරිම ඡායාරූප ගණන (10) දැනටමත් ඇත." } };
    expect(await sendPhoto(calls({ start: vi.fn(async () => ({ error: full, response: json(422, full) })) }), jpeg, text)).toEqual({
      status: "failed",
      message: full.error.message,
    });

    const field = { error: { code: "validation_failed", message: "Check the form.", fields: { bytes: ["This photo is larger than 10 MB."] } } };
    expect(await sendPhoto(calls({ start: vi.fn(async () => ({ error: field, response: json(422, field) })) }), jpeg, text)).toEqual({
      status: "failed",
      message: "This photo is larger than 10 MB.",
    });

    const proxy = calls({ put: vi.fn(async () => new Response("<html>Bad gateway</html>", { status: 400 })) });
    expect(await sendPhoto(proxy, jpeg, text)).toEqual({ status: "failed", message: text.unknown });
  });

  it("refuses a file that is not a photo type before asking the API", async () => {
    const api = calls();
    expect(await sendPhoto(api, new Blob(["x"], { type: "image/heic" }), text)).toEqual({ status: "failed", message: text.notPhoto });
    expect(api.start).not.toHaveBeenCalled();
  });
});

describe("the photos' helpers", () => {
  it("waits longer after each try on a weak signal, up to 30 seconds", () => {
    expect([0, 1, 2, 3, 4, 5, 9].map(retryDelay)).toEqual([2000, 5000, 10_000, 20_000, 30_000, 30_000, 30_000]);
  });

  it("reduces the longer side to 2048 px and never enlarges", () => {
    expect(fitWithin(4032, 3024, 2048)).toEqual({ width: 2048, height: 1536 });
    expect(fitWithin(3024, 4032, 2048)).toEqual({ width: 1536, height: 2048 });
    expect(fitWithin(800, 600, 2048)).toEqual({ width: 800, height: 600 });
  });

  it("moves a photo, within the list", () => {
    expect(moveItem(["a", "b", "c"], 2, 0)).toEqual(["c", "a", "b"]);
    expect(moveItem(["a", "b", "c"], 0, 1)).toEqual(["b", "a", "c"]);
    expect(moveItem(["a", "b", "c"], 2, 9)).toEqual(["a", "b", "c"]);
    expect(moveItem(["a", "b"], 5, 0)).toEqual(["a", "b"]);
  });

  it("keeps a photo that finished while the list was on its way", () => {
    const merged = mergePhotos([photo("a"), photo("b", "uploaded"), photo("new")], [photo("b"), photo("a")]);
    expect(merged.map((p) => [p.id, p.status])).toEqual([
      ["b", "ready"],
      ["a", "ready"],
      ["new", "ready"],
    ]);
  });

  it("counts ready photos against the minimum, and takes the first ready one as the cover", () => {
    const photos = [photo("a", "uploaded"), photo("b"), photo("c", "rejected")];
    expect(photoProgress({ photos, photo_rules: { min: 1, max: 10 } })).toEqual({ ready: 1, min: 1, max: 10, enough: true });
    expect(photoProgress({ photos: [photo("a", "uploaded")], photo_rules: { min: 1, max: 10 } }).enough).toBe(false);
    expect(photoProgress({ photos: [], photo_rules: { min: 0, max: 10 } }).enough).toBe(true);
    expect(coverOf(photos)?.id).toBe("b");
  });
});
