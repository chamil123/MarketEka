import { describe, expect, it } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { currentNav, navItems } from "./nav";

const items = navItems("si", getDictionary("si").nav);

describe("the bottom bar", () => {
  it("has the five places of 09 §4, in order, in the page's language", () => {
    expect(items.map((item) => item.key)).toEqual(["home", "search", "post", "messages", "account"]);
    expect(items.map((item) => item.href)).toEqual(["/si", "/si/ads", "/si/post", "/si/messages", "/si/account"]);
    expect(items[2].short).toBe("පළ කරන්න");
  });

  it("marks the place of the page being shown", () => {
    expect(currentNav("/si", items)).toBe("home");
    expect(currentNav("/si/", items)).toBe("home");
    expect(currentNav("/si/ads/colombo/cars", items)).toBe("search");
    expect(currentNav("/si/messages/123", items)).toBe("messages");
    expect(currentNav("/si/sign-in", items)).toBe("account");
    expect(currentNav("/si/postings", items)).toBeNull(); // not a page below /si/post
    expect(currentNav("/si/rules", items)).toBeNull();
  });
});
