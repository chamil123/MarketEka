import { describe, expect, it } from "vitest";
import { parsePrice } from "./price";

// The same cases as the API's PriceParser (apps/api/tests/Unit/Shared/MoneyTest.php).
describe("reading prices as people type them", () => {
  it.each([
    ["4850000", 4_850_000],
    ["Rs. 4,850,000", 4_850_000],
    ["LKR 12,500", 12_500],
    ["48.5 lakhs", 4_850_000],
    ["48.5lakhs", 4_850_000],
    ["48 lac", 4_800_000],
    ["4.85 million", 4_850_000],
    ["Rs 4.85mn", 4_850_000],
    ["1.25 crore", 12_500_000],
    ["850k", 850_000],
    ["ලක්ෂ 48.5", 4_850_000],
    ["රු. මිලියන 4.85", 4_850_000],
    ["කෝටි 2", 20_000_000],
    ["48.5 லட்சம்", 4_850_000],
    ["கோடி 1.25", 12_500_000],
    ["1234.56", 1_235],
  ])("%s", (input, rupees) => {
    expect(parsePrice(input)).toBe(rupees);
  });

  it.each([["call for price"], ["48 or 50 lakhs"], ["48 lakhs million"], ["48 lakhs negotiable"], [""]])("refuses %s", (input) => {
    expect(parsePrice(input)).toBeNull();
  });
});
