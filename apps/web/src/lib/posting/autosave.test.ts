import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { autosaver, type AutosaveStatus } from "./autosave";

describe("autosaver (K-2-09)", () => {
  beforeEach(() => vi.useFakeTimers());
  afterEach(() => vi.useRealTimers());

  function setUp(answers: boolean[] = []) {
    const sent: { body: string; leaving: boolean }[] = [];
    const statuses: AutosaveStatus[] = [];
    const saver = autosaver(
      async (body, leaving) => {
        sent.push({ body, leaving });
        return answers.length > 0 ? (answers.shift() as boolean) : true;
      },
      (status) => statuses.push(status),
      { delay: 1500, retry: 10_000 },
    );
    saver.start("A");
    return { saver, sent, statuses };
  }

  it("sends a change a moment after the last one, once", async () => {
    const { saver, sent, statuses } = setUp();
    saver.change("AB");
    await vi.advanceTimersByTimeAsync(1000);
    saver.change("ABC");
    await vi.advanceTimersByTimeAsync(1499);
    expect(sent).toEqual([]);

    await vi.advanceTimersByTimeAsync(1);
    expect(sent).toEqual([{ body: "ABC", leaving: false }]);
    expect(statuses).toEqual(["saving", "saved"]);
  });

  it("sends nothing when the form is back to what the server has", async () => {
    const { saver, sent } = setUp();
    saver.change("AB");
    saver.change("A");
    await vi.advanceTimersByTimeAsync(5000);
    expect(sent).toEqual([]);
  });

  it("sends what is waiting at once when the page is left", async () => {
    const { saver, sent } = setUp();
    saver.change("AB");
    await saver.leave();
    expect(sent).toEqual([{ body: "AB", leaving: true }]);
  });

  it("says when a send failed, and tries again", async () => {
    const { saver, sent, statuses } = setUp([false, true]);
    saver.change("AB");
    await vi.advanceTimersByTimeAsync(1500);
    expect(statuses).toEqual(["saving", "failed"]);

    await vi.advanceTimersByTimeAsync(10_000);
    expect(sent.map((s) => s.body)).toEqual(["AB", "AB"]);
    expect(statuses.at(-1)).toBe("saved");
  });

  it("sends nothing more once the step is saved for real", async () => {
    const { saver, sent } = setUp();
    saver.change("AB");
    saver.stop();
    saver.change("ABC");
    await vi.advanceTimersByTimeAsync(5000);
    await saver.leave();
    expect(sent).toEqual([]);
  });

  it("carries on saving after a save for real that failed", async () => {
    const { saver, sent } = setUp();
    saver.stop();
    saver.resume("AB");
    await vi.advanceTimersByTimeAsync(1500);
    expect(sent).toEqual([{ body: "AB", leaving: false }]);
  });
});
