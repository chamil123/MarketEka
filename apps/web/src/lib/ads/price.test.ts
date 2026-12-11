import { describe, expect, it } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { formatPriceFor, periodWord } from "./price";

describe("what a price is for (K-2-10)", () => {
  const per = getDictionary("en").ad.per;

  it("adds the period to a rent's or a hire's price, in the reader's language", () => {
    expect(formatPriceFor({ amount_minor: 5_000_000, currency: "LKR", period: "month" }, "en", per)).toBe("Rs. 50,000 per month");
    expect(formatPriceFor({ amount_minor: 1_200_000, currency: "LKR", period: "day" }, "si", getDictionary("si").ad.per)).toBe("රු. 12,000 දිනකට");
    expect(formatPriceFor({ amount_minor: 800_000, currency: "LKR", period: "night" }, "ta", getDictionary("ta").ad.per)).toBe("ரூ. 8,000 இரவுக்கு");
  });

  it("has words for every period the catalogue offers, in every language", () => {
    for (const locale of ["en", "si", "ta"] as const) {
      for (const period of ["hour", "day", "week", "month", "km", "night", "year"]) {
        expect(periodWord(period, getDictionary(locale).ad.per)).toMatch(/\S/);
      }
    }
  });

  it("leaves a sale's price alone, and a period it has no words for", () => {
    expect(formatPriceFor({ amount_minor: 485_000_000, currency: "LKR", period: null }, "en", per)).toBe("Rs. 4,850,000");
    expect(formatPriceFor({ amount_minor: 485_000_000, currency: "LKR" }, "en", per)).toBe("Rs. 4,850,000");
    expect(periodWord("fortnight", per)).toBeNull();
    expect(periodWord("toString", per)).toBeNull();
  });
});
