import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { textLang } from "@/i18n/text";
import { newKey } from "@/lib/chat/key";
import { loadOutbox, nextToSend, type Outgoing, outbox, retryDelay, saveOutbox, sendOnce } from "@/lib/chat/outbox";
import { dropWatcher, redraws } from "./ChatLive";
import { Outbox } from "./Composer";

vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: vi.fn(), push: vi.fn() }) }));

const KEY = "0123456789abcdef0123456789abcdef";
const item = (state: Outgoing["state"], key = KEY, extra: Partial<Outgoing> = {}): Outgoing => ({ key, body: "Is it still available?", state, tries: 0, ...extra });

function memoryStorage(): Storage {
  const data = new Map<string, string>();
  return {
    getItem: (k) => data.get(k) ?? null,
    setItem: (k, v) => void data.set(k, v),
    removeItem: (k) => void data.delete(k),
    clear: () => data.clear(),
    key: () => null,
    get length() {
      return data.size;
    },
  };
}

describe("sending on a weak signal (K-4-02)", () => {
  it("gives each message its own key, as the API accepts them", () => {
    const keys = new Set(Array.from({ length: 50 }, newKey));
    expect(keys.size).toBe(50);
    for (const key of keys) expect(key).toMatch(/^[0-9a-f]{32}$/);
  });

  it("sends with the key, and tells a refusal from a lost connection", async () => {
    const POST = vi
      .fn()
      .mockResolvedValueOnce({ data: { data: { id: "x" } }, response: { status: 201 } })
      .mockRejectedValueOnce(new TypeError("Failed to fetch"))
      .mockResolvedValueOnce({ data: undefined, error: {}, response: { status: 502 } })
      .mockResolvedValueOnce({ data: undefined, error: {}, response: { status: 419 } })
      .mockResolvedValueOnce({ data: undefined, error: { error: { code: "too_many_requests", message: "Wait a minute." } }, response: { status: 429 } })
      .mockResolvedValueOnce({ data: undefined, error: "<html>", response: { status: 409 } });
    const api = { POST } as never;

    expect(await sendOnce(api, "C1", item("queued"), "Something went wrong")).toEqual({ result: "sent" });
    expect(POST).toHaveBeenCalledWith("/conversations/{id}/messages", expect.objectContaining({ params: { path: { id: "C1" } }, body: { body: "Is it still available?", client_key: KEY } }));
    expect(POST.mock.calls[0][1].signal).toBeInstanceOf(AbortSignal);

    expect(await sendOnce(api, "C1", item("queued"), "x")).toEqual({ result: "retry" });
    expect(await sendOnce(api, "C1", item("queued"), "x")).toEqual({ result: "retry" });
    expect(await sendOnce(api, "C1", item("queued"), "x")).toEqual({ result: "retry" });
    expect(await sendOnce(api, "C1", item("queued"), "x")).toEqual({ result: "refused", problem: "Wait a minute." });
    expect(await sendOnce(api, "C1", item("queued"), "Something went wrong")).toEqual({ result: "refused", problem: "Something went wrong" });
  });

  it("tries again after 2, 5, 10 and 20 seconds, then every 30", () => {
    expect([1, 2, 3, 4, 5, 6, 40].map(retryDelay)).toEqual([2_000, 5_000, 10_000, 20_000, 30_000, 30_000, 30_000]);
  });

  it("follows each message from writing to the conversation showing it", () => {
    const [a, b] = ["a".repeat(32), "b".repeat(32)];
    let items = outbox([], { type: "write", key: a, body: "First" });
    items = outbox(items, { type: "write", key: b, body: "Second" });
    expect(items.map((it) => [it.body, it.state])).toEqual([
      ["First", "queued"],
      ["Second", "queued"],
    ]);

    // No connection: it waits, counting the tries, then goes again.
    items = outbox(outbox(items, { type: "sending", key: a }), { type: "result", key: a, outcome: { result: "retry" } });
    items = outbox(outbox(items, { type: "sending", key: a }), { type: "result", key: a, outcome: { result: "retry" } });
    expect(items[0]).toMatchObject({ state: "waiting", tries: 2 });
    items = outbox(items, { type: "retry" });
    expect(items[0].state).toBe("queued");

    // Sent: shown as sent until the conversation shows it, then gone from here.
    items = outbox(outbox(items, { type: "sending", key: a }), { type: "result", key: a, outcome: { result: "sent" } });
    expect(items[0].state).toBe("sent");
    items = outbox(items, { type: "shown", keys: [a, "c".repeat(32)] });
    expect(items.map((it) => it.key)).toEqual([b]);

    // Refused: kept with the reason until the member edits or removes it.
    items = outbox(items, { type: "result", key: b, outcome: { result: "refused", problem: "Closed." } });
    expect(items[0]).toMatchObject({ state: "refused", problem: "Closed.", body: "Second" });
    expect(outbox(items, { type: "remove", key: b })).toEqual([]);

    // Kept from before a reload: first, without doubles.
    const kept = [item("queued", "d".repeat(32))];
    expect(outbox([item("queued", "d".repeat(32)), item("queued", "e".repeat(32))], { type: "load", items: kept }).map((it) => it.key[0])).toEqual(["d", "e"]);
  });

  it("keeps the list as it is when nothing changes, but always takes an answer", () => {
    const items = [item("queued")];
    expect(outbox(items, { type: "retry" })).toBe(items);
    expect(outbox(items, { type: "shown", keys: ["z".repeat(32)] })).toBe(items);
    // An answer for a message shown meanwhile: a new list, so the next one is looked for.
    expect(outbox(items, { type: "result", key: "z".repeat(32), outcome: { result: "sent" } })).not.toBe(items);
  });

  it("sends one message at a time, in the order written", () => {
    expect(nextToSend([item("queued", "a".repeat(32)), item("queued", "b".repeat(32))])?.key).toBe("a".repeat(32));
    // The first still on its way or waiting for its next try: the next one waits behind it.
    expect(nextToSend([item("sending", "a".repeat(32)), item("queued", "b".repeat(32))])).toBeNull();
    expect(nextToSend([item("waiting", "a".repeat(32)), item("queued", "b".repeat(32))])).toBeNull();
    // Sent and refused ones do not hold the others back.
    expect(nextToSend([item("sent", "a".repeat(32)), item("refused", "c".repeat(32)), item("queued", "b".repeat(32))])?.key).toBe("b".repeat(32));
    expect(nextToSend([])).toBeNull();
  });

  it("keeps unsent messages on the device across a reload, and sends those on their way again", () => {
    const storage = memoryStorage();
    saveOutbox(storage, "C1", [item("sending", "a".repeat(32)), item("waiting", "b".repeat(32), { tries: 3 }), item("refused", "c".repeat(32), { problem: "No." }), item("sent", "d".repeat(32))]);

    expect(loadOutbox(storage, "C1").map((it) => [it.key[0], it.state])).toEqual([
      ["a", "queued"],
      ["b", "queued"],
      ["c", "refused"],
    ]);
    expect(loadOutbox(storage, "C2")).toEqual([]);

    // Nothing left: nothing kept.
    saveOutbox(storage, "C1", [item("sent")]);
    expect(storage.length).toBe(0);

    // Anything else in that place is ignored.
    storage.setItem("marketeka.chat.outbox.C1", JSON.stringify([{ key: "bad key", body: "x", state: "queued", tries: 0 }, 42]));
    expect(loadOutbox(storage, "C1")).toEqual([]);
    storage.setItem("marketeka.chat.outbox.C1", "{not json");
    expect(loadOutbox(storage, "C1")).toEqual([]);
    expect(loadOutbox(undefined, "C1")).toEqual([]);
  });

  it("shows where each waiting message is, and never loses a refused one's words", () => {
    const t = { ...getDictionary("ta").chat, unknown: "" };
    const markup = renderToStaticMarkup(
      <Outbox
        items={[
          item("sending", "a".repeat(32), { body: "ඔබ කොහේද?" }),
          item("waiting", "b".repeat(32), { tries: 2 }),
          item("refused", "c".repeat(32), { body: "Pay at https://x.example", problem: "இந்த உரையாடல் மூடப்பட்டுள்ளது." }),
          item("sent", "d".repeat(32)),
        ]}
        t={t}
        onRetry={() => undefined}
        onEdit={() => undefined}
        onRemove={() => undefined}
      />,
    );

    expect(markup).toContain(`aria-label="${t.pendingLabel}"`);
    expect(markup).toContain('lang="si">ඔබ කොහේද?</p>');
    expect(markup).toContain(t.sending);
    expect(markup).toContain(`<span role="status">${t.notSent}</span>`);
    expect(markup).toContain(t.retryNow);
    expect(markup).toContain('<p role="alert" class="text-danger">இந்த உரையாடல் மூடப்பட்டுள்ளது.</p>');
    expect(markup).toContain(`>${t.edit}</button>`);
    expect(markup).toContain(`>${t.remove}</button>`);
    // Still plain text: a link in a message is never clickable.
    expect(markup).toContain("Pay at https://x.example");
    expect(markup).not.toContain("href=");
    expect(markup).toContain(`✓ </span>${t.sent}`);
  });
});

describe("the socket's connection (K-4-02)", () => {
  it("catches up after a drop, but not on the first connection", () => {
    const watch = dropWatcher();
    const seen = (state: string) => watch(state);

    expect(seen("connecting")).toEqual({ connected: false, catchUp: false });
    expect(seen("connected")).toEqual({ connected: true, catchUp: false });
    // A weak signal: the socket drops, tries, gives up for a while, then comes back.
    expect(seen("connecting")).toEqual({ connected: false, catchUp: false });
    expect(seen("unavailable")).toEqual({ connected: false, catchUp: false });
    expect(seen("connecting")).toEqual({ connected: false, catchUp: false });
    expect(seen("connected")).toEqual({ connected: true, catchUp: true });
    // Once per drop.
    expect(seen("connected")).toEqual({ connected: true, catchUp: false });
  });
});

describe("what a page does with a change it hears (K-4-02)", () => {
  it("redraws a conversation for its own changes only, and the inbox for messages and reads", () => {
    expect(redraws({ conversation: "C1", what: "delivered" }, "C1")).toBe(true);
    expect(redraws({ conversation: "C2", what: "message" }, "C1")).toBe(false);
    expect(redraws({ conversation: "C2", what: "message" })).toBe(true);
    expect(redraws({ conversation: "C2", what: "read" })).toBe(true);
    expect(redraws({ conversation: "C2", what: "delivered" })).toBe(false);
  });
});

describe("the language of a member's text", () => {
  it("is the script of most of its letters, as the API decides it", () => {
    expect(textLang("ඔබ කොහේද?")).toBe("si");
    expect(textLang("தயவுசெய்து")).toBe("ta");
    expect(textLang("Is it still available?")).toBe("en");
    expect(textLang("ඔව්. Pay the deposit")).toBe("en");
    expect(textLang("මම කැමතියි. Pay deposit")).toBeUndefined();
    expect(textLang("12345 !!")).toBeUndefined();
    expect(textLang("Axio එක තවම තියෙනවද? මට බලන්න ඕනේ")).toBe("si");
  });
});
