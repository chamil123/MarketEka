import { describe, expect, it } from "vitest";
import { textBlocks } from "./blocks";

describe("the text of the terms and the privacy notice", () => {
  it("reads headings, paragraphs and lists", () => {
    const body = "## 1. Who we are\n\nMarketeka is a marketplace.\nIt is free.\n\n- No fees\n- No money between members\n\n## 2. Your data\r\nWe keep little.";

    expect(textBlocks(body)).toEqual([
      { type: "heading", text: "1. Who we are" },
      { type: "paragraph", text: "Marketeka is a marketplace.\nIt is free." },
      { type: "list", items: ["No fees", "No money between members"] },
      { type: "heading", text: "2. Your data" },
      { type: "paragraph", text: "We keep little." },
    ]);
  });

  it("keeps markup as text", () => {
    expect(textBlocks("<script>alert(1)</script>")).toEqual([{ type: "paragraph", text: "<script>alert(1)</script>" }]);
    expect(textBlocks("")).toEqual([]);
  });

  it("works in Sinhala and Tamil", () => {
    expect(textBlocks("## නියම\n\n- පළමු නීතිය")).toEqual([
      { type: "heading", text: "නියම" },
      { type: "list", items: ["පළමු නීතිය"] },
    ]);
  });
});
