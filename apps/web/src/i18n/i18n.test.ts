import { describe, expect, it } from "vitest";
import { LOCALES } from "./config";
import { DICTIONARIES } from "./dictionaries";
import { fill } from "./fill";
import { formatClockTime, formatDate, formatDateTime, formatFileSize, formatPrice, formatRelative } from "./format";
import { alternatesFor } from "./metadata";
import { pickLocale } from "./negotiate";
import { localeOf, localePath, switchLocalePath } from "./paths";
import { normalizeText, textLength, truncateText } from "./text";

describe("choosing a language for a bare URL", () => {
  it("prefers the remembered choice", () => {
    expect(pickLocale({ cookie: "ta", acceptLanguage: "si-LK,si;q=0.9", fallback: "en" })).toBe("ta");
  });

  it("reads Accept-Language by quality, matching si-LK to si", () => {
    expect(pickLocale({ acceptLanguage: "fr;q=0.9,si-LK;q=0.8,en;q=0.5", fallback: "en" })).toBe("si");
    expect(pickLocale({ acceptLanguage: "ta-IN", fallback: "en" })).toBe("ta");
  });

  it("ignores a bad cookie and unsupported languages", () => {
    expect(pickLocale({ cookie: "fr", acceptLanguage: "de-DE,fr", fallback: "en" })).toBe("en");
    expect(pickLocale({ fallback: "si" })).toBe("si");
  });
});

describe("paths", () => {
  it("keeps the visitor on the same page in another language", () => {
    expect(switchLocalePath("/si/ads/colombo/cars?page=2", "ta")).toBe("/ta/ads/colombo/cars?page=2");
    expect(switchLocalePath("/si", "en")).toBe("/en");
    expect(switchLocalePath("/ads", "si")).toBe("/si/ads");
  });

  it("finds and builds language prefixes", () => {
    expect(localeOf("/ta/ad/x")).toBe("ta");
    expect(localeOf("/about")).toBeNull();
    expect(localePath("si", "ads")).toBe("/si/ads");
    expect(localePath("en")).toBe("/en");
  });

  it("links every language version and an x-default", () => {
    expect(alternatesFor("si", "/ads")).toEqual({
      canonical: "/si/ads",
      languages: { "en-LK": "/en/ads", "si-LK": "/si/ads", "ta-LK": "/ta/ads", "x-default": "/ads" },
    });
  });
});

describe("formatting, matching the API", () => {
  it("formats prices the way Sri Lankan ads show them", () => {
    expect(formatPrice(485_000_000, "en")).toBe("Rs. 4,850,000");
    expect(formatPrice(485_000_000, "si")).toBe("රු. 4,850,000");
    expect(formatPrice(485_000_000, "ta")).toBe("ரூ. 4,850,000");
    expect(formatPrice(390_050, "en", "LKR", true)).toBe("Rs. 3,900.50");
  });

  it("shows dates in Colombo time", () => {
    // 20:00 UTC on 24 Jan is already 25 Jan in Colombo
    expect(formatDate("2027-01-24T20:00:00Z", "en")).toBe("25 Jan 2027");
    expect(formatDate("2027-01-24T20:00:00Z", "ta")).toBe("25 ஜன., 2027");
    expect(formatDate("2027-01-24T20:00:00Z", "si")).toMatch(/2027.*25/);
    // 04:45 UTC is 10:15 in Colombo (UTC+5:30).
    expect(formatDateTime("2026-11-28T04:45:00Z", "en")).toMatch(/^28 Nov 2026, 10:15/);
  });

  it("writes a time of day in the market's time, as given", () => {
    // The clock the language uses: "22:00" or "10:00 pm", never shifted by a time zone.
    expect(formatClockTime("22:00", "en")).toMatch(/^(22:00|10:00\s?pm)$/i);
    expect(formatClockTime("07:00", "en")).toMatch(/^(07:00|7:00\s?am)$/i);
    for (const locale of ["si", "ta"] as const) expect(formatClockTime("22:00", locale)).toMatch(/(22|10)[:.]00/);
    expect(formatClockTime("late", "en")).toBe("late");
  });

  it("writes a file's size in KB or MB", () => {
    expect(formatFileSize(300)).toBe("1 KB");
    expect(formatFileSize(840_000)).toBe("820 KB");
    expect(formatFileSize(3_565_158)).toBe("3.4 MB");
  });

  it("says how long ago", () => {
    const now = new Date("2026-11-27T08:00:00Z");
    expect(formatRelative("2026-11-27T06:00:00Z", "en", now)).toBe("2 hours ago");
    expect(formatRelative("2026-11-26T08:00:00Z", "en", now)).toBe("yesterday");
  });
});

describe("text, with the API's Unicode policy", () => {
  it("normalises like the API", () => {
    expect(normalizeText("﻿  Toyota​  Axio\t 2017 ")).toBe("Toyota Axio 2017");
    expect(normalizeText("ශ්‍රී")).toBe("ශ්‍රී");
    expect(normalizeText("கடை‍")).toBe("கடை");
  });

  it("counts grapheme clusters and never cuts a conjunct in half", () => {
    expect(textLength("ශ්‍රී ලංකා")).toBe(5);
    expect(truncateText("ශ්‍රී ලංකාව ගැන", 6)).toBe("ශ්‍රී ලංකා…");
    expect(truncateText("අලුත් ව්‍යාපාර", 6)).toBe("අලුත්…");
  });
});

describe("dictionaries", () => {
  const flatten = (value: unknown, prefix = ""): Record<string, string> =>
    typeof value === "string"
      ? { [prefix]: value }
      : Object.entries(value as Record<string, unknown>).reduce(
          (all, [key, child]) => ({ ...all, ...flatten(child, prefix ? `${prefix}.${key}` : key) }),
          {},
        );

  const scripts = { en: /[A-Za-z]/, si: /[඀-෿]/, ta: /[஀-௿]/ };

  it.each(LOCALES)("%s has every key, written in its own script", (locale) => {
    const english = flatten(DICTIONARIES.en);
    const translated = flatten(DICTIONARIES[locale]);

    expect(Object.keys(translated).sort()).toEqual(Object.keys(english).sort());
    for (const [key, text] of Object.entries(translated)) {
      expect(text.trim(), key).not.toBe("");
      expect(scripts[locale].test(text), `${locale}.${key} is not in its script`).toBe(true);
      expect(text, `${locale}.${key} is not NFC`).toBe(text.normalize("NFC"));
    }
  });

  it.each(LOCALES)("%s keeps the placeholders of the English text", (locale) => {
    const english = flatten(DICTIONARIES.en);
    const translated = flatten(DICTIONARIES[locale]);
    const placeholders = (text: string) => (text.match(/\{\w+\}/g) ?? []).sort();

    for (const [key, text] of Object.entries(english)) {
      expect(placeholders(translated[key]), `${locale}.${key}`).toEqual(placeholders(text));
    }
  });

  it("fills placeholders, and leaves a missing one visible", () => {
    expect(fill("Step {n} of {total}", { n: 1, total: 2 })).toBe("Step 1 of 2");
    expect(fill(DICTIONARIES.si.signIn.sentBySms, { phone: "077 123 4567" })).toContain("077 123 4567");
    expect(fill("Sent to {phone}", {})).toBe("Sent to {phone}");
  });
});
