import { describe, expect, it } from "vitest";
import { formatCountdown, secondsUntil } from "./countdown";
import { parseEmail } from "./email";
import { codeDigits, parseMobile } from "./phone";
import { afterSignInPath, safeNextPath, signInPath } from "./redirect";

describe("mobile numbers, read as the API reads them", () => {
  it.each([
    ["077 123 4567", "+94771234567"],
    ["+94 77 123 4567", "+94771234567"],
    ["0094-77-123-4567", "+94771234567"],
    ["94771234567", "+94771234567"],
    ["(078) 123 4567", "+94781234567"],
    ["０７７１２３４５６７", "+94771234567"], // full-width digits from some keyboards
    ["079 123 4567", null], // not a mobile range
    ["011 234 5678", null], // a fixed line
    ["+44 7700 900123", null],
    ["077 123 456", null],
  ])("%s", (typed, e164) => {
    expect(parseMobile(typed)?.e164 ?? null).toBe(e164);
  });

  it("shows the number as people write it", () => {
    expect(parseMobile("+94771234567")?.national).toBe("077 123 4567");
  });

  it("keeps only the digits of a code", () => {
    expect(codeDigits("482 913")).toBe("482913");
    expect(codeDigits("4829131234")).toBe("482913");
    expect(codeDigits("abc")).toBe("");
  });
});

describe("the page after signing in", () => {
  it("accepts a path on this site, with its query", () => {
    expect(safeNextPath("/si/post?category=cars#photos", "en")).toBe("/si/post?category=cars#photos");
    expect(safeNextPath("/ta/messages", "ta")).toBe("/ta/messages");
  });

  it.each([
    ["https://evil.example/en/account"],
    ["//evil.example/en"],
    ["/\evil.example"],
    ["/%2F%2Fevil.example"],
    ["/\tevil"],
    ["javascript:alert(1)"],
    ["/about"], // not inside a language tree
    ["/en/sign-in"], // would loop
    ["/si/sign-in/google?code=x"], // Google's return, used once
    [""],
    [null],
  ])("refuses %s and goes to the account page", (next) => {
    expect(safeNextPath(next, "si")).toBe("/si/account");
  });

  it("builds the sign-in link with its return path", () => {
    expect(signInPath("si", "/si/post?x=1")).toBe("/si/sign-in?next=%2Fsi%2Fpost%3Fx%3D1");
    expect(signInPath("en")).toBe("/en/sign-in");
  });
});

describe("email addresses, read as the API reads them (K-1-12)", () => {
  it.each([
    [" Dilani.Perera@Example.COM ", "dilani.perera@example.com"],
    ["owner+marketeka@mail.lk", "owner+marketeka@mail.lk"],
    ["name@localhost", null], // no dot in the domain
    ["name@[127.0.0.1]", null], // an IP address
    ["name@example..com", null],
    ["two@@example.com", null],
    ["077 123 4567", null],
    ["", null],
  ])("reads %s as %s", (typed, address) => {
    expect(parseEmail(typed)).toBe(address);
  });
});

describe("the wait before another code", () => {
  it("counts down in whole seconds, never below zero", () => {
    expect(secondsUntil(31_000, 1_000)).toBe(30);
    expect(secondsUntil(31_000, 30_500)).toBe(1);
    expect(secondsUntil(31_000, 40_000)).toBe(0);
  });

  it("shows minutes and seconds", () => {
    expect(formatCountdown(30)).toBe("0:30");
    expect(formatCountdown(300)).toBe("5:00");
    expect(formatCountdown(61)).toBe("1:01");
    expect(formatCountdown(-5)).toBe("0:00");
  });
});

describe("the page right after signing in", () => {
  it("goes on to the page asked for, or the account", () => {
    expect(afterSignInPath("/si/post", "si", [])).toBe("/si/post");
    expect(afterSignInPath(null, "ta", [])).toBe("/ta/account");
  });

  it("asks for the documents first when some wait for acceptance, then goes on", () => {
    expect(afterSignInPath("/si/post", "si", ["terms"])).toBe("/si/account/terms?next=%2Fsi%2Fpost");
    expect(afterSignInPath("https://evil.example", "en", ["privacy"])).toBe("/en/account/terms?next=%2Fen%2Faccount");
  });
});
