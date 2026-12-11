import { describe, expect, it } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { searchHeading } from "./heading";

const cars = { slug: "cars", name: "Cars", path: ["Vehicles", "Cars"], trail: [{ slug: "vehicles", name: "Vehicles" }, { slug: "cars", name: "Cars" }] };
const kandy = { slug: "kandy", name: "Kandy", level: "district" as const, path: [] };

describe("the heading of a results page (K-3-07)", () => {
  it("names the category and the place in each language", () => {
    const en = getDictionary("en");
    expect(searchHeading(en, { category: cars, place: kandy })).toBe("Cars in Kandy");
    expect(searchHeading(en, { category: null, place: kandy })).toBe("Ads in Kandy");
    expect(searchHeading(en, { category: cars, place: null })).toBe("Cars");
    expect(searchHeading(en, { category: null, place: null })).toBe(en.nav.search);

    const si = getDictionary("si");
    expect(searchHeading(si, { category: { ...cars, name: "කාර්" }, place: { ...kandy, name: "මහනුවර" } })).toBe("මහනුවර ප්‍රදේශයේ කාර්");
    expect(searchHeading(getDictionary("ta"), { category: null, place: { ...kandy, name: "கண்டி" } })).toBe("கண்டி விளம்பரங்கள்");
  });
});
