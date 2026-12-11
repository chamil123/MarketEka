import { describe, expect, it } from "vitest";
import type { MyAppeal } from "@/lib/api/posting";
import { appealTextFits, appealView } from "./appeal";

const base: MyAppeal = { can_appeal: false, until: null, closed_because: null, appeal: null };

describe("what the status page says about appealing (K-2-19)", () => {
  it("offers the appeal while the last decision can be appealed, until its date", () => {
    expect(appealView({ ...base, can_appeal: true, until: "2026-12-12T10:00:00Z" })).toEqual({ kind: "form", until: "2026-12-12T10:00:00Z" });
  });

  it("shows an appeal once sent, whatever else the answer says", () => {
    const sent = { status: "upheld" as const, text: "The photo is mine.", sent_at: "2026-11-28T10:00:00Z", decided_at: "2026-11-29T10:00:00Z", outcome_note: "Photo 3 shows a number." };
    expect(appealView({ ...base, appeal: sent })).toEqual({ kind: "sent", appeal: sent });
  });

  it("says why a standing decision cannot be appealed, and says nothing when there is none", () => {
    expect(appealView({ ...base, closed_because: "expired" })).toEqual({ kind: "closed", because: "expired" });
    expect(appealView({ ...base, closed_because: "rule" })).toEqual({ kind: "closed", because: "rule" });
    expect(appealView({ ...base, closed_because: "none" })).toEqual({ kind: "nothing" });
    expect(appealView(null)).toEqual({ kind: "nothing" });
  });

  it("counts an appeal's length in letters as a person reads them, in any script", () => {
    expect(appealTextFits("Too short")).toBe(false);
    expect(appealTextFits("The phone number is in the photo by mistake.")).toBe(true);
    // 20 Sinhala letters, several made of more than one code point: fits.
    expect(appealTextFits("ක්‍රි".repeat(20))).toBe(true);
    expect(appealTextFits("x".repeat(1001))).toBe(false);
  });
});
