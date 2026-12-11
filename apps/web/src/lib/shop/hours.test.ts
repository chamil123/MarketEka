import { describe, expect, it } from "vitest";
import { colomboClock, openState, type Hours } from "./hours";

const week: Hours = {
  mon: { opens: "08:30", closes: "17:30" },
  tue: { opens: "08:30", closes: "17:30" },
  wed: { opens: "08:30", closes: "17:30" },
  thu: { opens: "08:30", closes: "17:30" },
  fri: { opens: "08:30", closes: "17:30" },
  sat: { opens: "09:00", closes: "24:00" },
  sun: null,
};

describe("a shop's opening hours (K-5-03)", () => {
  it("reads the day and time in Sri Lanka, not on the server's clock", () => {
    // Monday 7 Dec 2026, 22:00 UTC is Tuesday 03:30 in Colombo (UTC+5:30).
    expect(colomboClock(new Date("2026-12-07T22:00:00Z"))).toEqual({ day: "tue", time: "03:30" });
    expect(colomboClock(new Date("2026-12-07T03:00:00Z"))).toEqual({ day: "mon", time: "08:30" });
  });

  it("is open from the opening time up to, not at, the closing time", () => {
    expect(openState(week, new Date("2026-12-07T03:00:00Z"))).toEqual({ open: true, until: "17:30" });
    expect(openState(week, new Date("2026-12-07T02:59:00Z"))).toEqual({ open: false });
    expect(openState(week, new Date("2026-12-07T12:00:00Z"))).toEqual({ open: false });
  });

  it("stays open until midnight when it closes at 24:00, and is closed on a day off", () => {
    expect(openState(week, new Date("2026-12-12T18:29:00Z"))).toEqual({ open: true, until: "24:00" });
    expect(openState(week, new Date("2026-12-13T06:00:00Z"))).toEqual({ open: false });
  });
});
