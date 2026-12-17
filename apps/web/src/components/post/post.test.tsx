import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { audit } from "@/lib/a11y/audit";
import type { Draft } from "@/lib/api/posting";
import { AdPreview } from "./AdPreview";
import { PhotosStep } from "./PhotosStep";
import { PlaceContactForm } from "./PlaceContactForm";
import { PostSteps } from "./PostSteps";
import { stepToFix } from "./SubmitDraftButton";

// The place step moves on with the router.
vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }) }));

describe("the posting wizard's steps (09 §5.5)", () => {
  it("names the five steps in the page's language and marks the current one", () => {
    const markup = renderToStaticMarkup(<PostSteps t={getDictionary("si")} current={2} />);

    expect(markup).toContain("පියවර 2 / 5");
    for (const step of ["කුමක්ද", "ඡායාරූප", "විස්තර", "ස්ථානය සහ සම්බන්ධතා", "පරීක්ෂා කර පළ කරන්න"]) {
      expect(markup).toContain(step);
    }
    expect(markup.match(/aria-current="step"/g)).toHaveLength(1);
  });

  it("has a word for every ad type the API knows", () => {
    for (const locale of ["en", "si", "ta"] as const) {
      expect(Object.keys(getDictionary(locale).post.adTypes).sort()).toEqual(["job", "rent", "sell", "service", "wanted"]);
    }
  });
});

describe("the photos step (K-2-05)", () => {
  const ready = (id: string) => ({
    id,
    status: "ready" as const,
    position: 0,
    width: 800,
    height: 600,
    url: `https://api.test/${id}/full`,
    thumb_url: `https://api.test/${id}/thumb`,
    rejection: null,
    advice: [] as string[],
  });
  const draft = (photos: Draft["photos"], min = 1): Draft =>
    ({
      id: "01JDRAFT0000000000000000000",
      category: { slug: "cars", path: ["වාහන", "කාර්"] },
      ad_type: "sell",
      listing_id: null,
      step: 2,
      values: [],
      photos,
      photo_rules: { min, max: 10 },
      missing: [],
      details: null,
      place: null,
      contact: null,
      created_at: null,
      progress: null,
      schedule: { at: null, failed: null },
      updated_at: null,
    }) as Draft;
  const t = getDictionary("si");
  const text = { ...t.post.photos, network: t.errors.network, unknown: t.errors.unknown };

  it("offers the camera and the gallery, and holds Continue until a photo is ready", () => {
    const markup = renderToStaticMarkup(<PhotosStep locale="si" draft={draft([])} t={text} />);

    expect(markup).toContain('capture="environment"');
    expect(markup).toContain('accept="image/*"');
    expect(markup).toContain("ඡායාරූපයක් ගන්න");
    expect(markup).toContain("ඡායාරූප තෝරන්න");
    expect(markup).toContain("ඡායාරූප 10 න් 0");
    expect(markup).toMatch(/aria-disabled="true"[^>]*>විස්තර වෙත ඉදිරියට/);
    expect(markup).toContain("ඡායාරූප පසුව එක් කරන්න");
    // The seller is told that the Marketeka mark goes on their photos (D27).
    expect(markup).toContain("Marketeka ලකුණක්");
  });

  it("shows the photos in order, the first ready one as the cover, with buttons to move and remove", () => {
    const markup = renderToStaticMarkup(
      <PhotosStep
        locale="si"
        draft={draft([ready("a"), ready("b"), { ...ready("c"), status: "rejected", url: null, thumb_url: null, rejection: "මෙම ගොනුව ඡායාරූපයක් නොවේ." }])}
        t={text}
      />,
    );

    expect(markup.indexOf("https://api.test/a/thumb")).toBeLessThan(markup.indexOf("https://api.test/b/thumb"));
    expect(markup.match(/>කවරය</g)).toHaveLength(1);
    expect(markup).toContain('aria-label="ඉදිරියට ගෙන යන්න"');
    expect(markup).toContain('aria-label="ඉවත් කරන්න"');
    expect(markup).toContain("මෙම ගොනුව ඡායාරූපයක් නොවේ.");
    // Two kept photos of ten; Continue is open.
    expect(markup).toContain("ඡායාරූප 10 න් 2");
    expect(markup).not.toMatch(/aria-disabled="true"[^>]*>විස්තර වෙත ඉදිරියට/);
  });

  it("tells the seller when a photo looks dark or blurred, and keeps the photo all the same (K-7-05)", () => {
    const dark = "මෙම ඡායාරූපය අඳුරු ලෙස පෙනේ. හැකි නම්, දිවා එළියේ හෝ විදුලි පහන් දල්වා නැවත ගන්න. ඔබට එය තබා ගැනීමටද හැකිය.";
    const blurred = "මෙම ඡායාරූපය බොඳ වී ඇති ලෙස පෙනේ. හැකි නම්, දුරකථනය නොසෙල්වී අල්ලාගෙන නැවත ගන්න. ඔබට එය තබා ගැනීමටද හැකිය.";
    const markup = renderToStaticMarkup(<PhotosStep locale="si" draft={draft([ready("a"), { ...ready("b"), advice: [dark, blurred] }])} t={text} />);

    expect(markup).toContain(dark);
    expect(markup).toContain(blurred);
    // Advice, not a refusal: it is not an alert, both photos count, and Continue is open.
    expect(markup).not.toContain('role="alert"');
    expect(markup).toContain("ඡායාරූප 10 න් 2");
    expect(markup).not.toMatch(/aria-disabled="true"[^>]*>විස්තර වෙත ඉදිරියට/);
    expect(audit(markup)).toEqual([]);
  });

  it("passes the accessibility audit, empty or with photos (K-4-26)", () => {
    expect(audit(renderToStaticMarkup(<PhotosStep locale="si" draft={draft([])} t={text} />))).toEqual([]);
    expect(audit(renderToStaticMarkup(<PhotosStep locale="si" draft={draft([ready("a"), ready("b")])} t={text} />))).toEqual([]);
  });

  it("says photos are optional when the ad needs none", () => {
    const markup = renderToStaticMarkup(<PhotosStep locale="en" draft={draft([], 0)} t={{ ...getDictionary("en").post.photos, network: "", unknown: "" }} />);
    expect(markup).toContain("Photos are optional for this ad");
    expect(markup).not.toContain("Add photos later");
  });

  it("has every photo text in every language", () => {
    const keys = Object.keys(getDictionary("en").post.photos).sort();
    for (const locale of ["si", "ta"] as const) {
      expect(Object.keys(getDictionary(locale).post.photos).sort()).toEqual(keys);
    }
  });
});

describe("the check step (K-2-08)", () => {
  const draft = {
    id: "01JDRAFT0000000000000000000",
    category: { slug: "cars", path: ["Vehicles", "Cars"] },
    ad_type: "sell",
    listing_id: null,
    step: 5,
    values: [
      { key: "vehicle_brand", field: "වෙළඳ නාමය", value: "toyota", label: "Toyota" },
      { key: "mileage_km", field: "ධාවන දුර", value: 85000, label: "85000 km" },
    ],
    photos: [
      { id: "p1", status: "ready", position: 0, width: 800, height: 600, url: "https://api.test/p1/full", thumb_url: "https://api.test/p1/thumb", rejection: null, advice: [] },
      { id: "p2", status: "ready", position: 1, width: 800, height: 600, url: "https://api.test/p2/full", thumb_url: "https://api.test/p2/thumb", rejection: null, advice: [] },
    ],
    photo_rules: { min: 1, max: 10 },
    missing: [],
    details: { title: "Toyota Axio 2017", description: ["One owner.", "Full service record."].join(String.fromCharCode(10)), price: { amount_minor: 485_000_000, currency: "LKR", period: null }, price_confirmed: false, negotiable: true },
    place: { district: { slug: "colombo", name: "කොළඹ" }, city: { slug: "angulana", name: "අඟුලාන" } },
    contact: { chat: true, phones: ["071 222 3333"], whatsapp: true },
    created_at: null,
    progress: null,
    schedule: { at: null, failed: null },
    updated_at: null,
  } as Draft;

  it("shows the ad as buyers will see it, in the page's language", () => {
    const markup = renderToStaticMarkup(<AdPreview draft={draft} locale="si" t={getDictionary("si")} />);

    expect(markup).toContain("https://api.test/p1/full");
    expect(markup).toContain("https://api.test/p2/thumb");
    expect(markup).toContain("Toyota Axio 2017");
    expect(markup).toContain("4,850,000");
    expect(markup).toContain("සාකච්ඡා කළ හැක");
    expect(markup).toContain("අඟුලාන, කොළඹ");
    expect(markup).toContain("<dt");
    expect(markup).toContain("ධාවන දුර");
    expect(markup).toContain("85000 km");
    expect(markup).toContain("071 222 3333");
    expect(markup).toContain("Marketeka හි චැට්");
  });

  it("passes the accessibility audit (K-4-26)", () => {
    expect(audit(renderToStaticMarkup(<AdPreview draft={draft} locale="ta" t={getDictionary("ta")} />))).toEqual([]);
  });

  it("sends the seller to the step that fixes what the API named", () => {
    expect(stepToFix(["details.values.year_made"])).toBe("/details");
    expect(stepToFix(["photos", "details", "place"])).toBe("/details");
    expect(stepToFix(["photos"])).toBe("/photos");
    expect(stepToFix(["contact.phones.0"])).toBe("/place");
    expect(stepToFix([])).toBeNull();
  });
});

describe("saving as the seller types (K-2-09)", () => {
  const en = getDictionary("en");
  const placeText = {
    ...en.post.place,
    title: en.post.steps.place,
    save: en.post.details.save,
    saving: en.post.details.saving,
    fix: en.post.details.fix,
    autosave: en.post.autosave,
    neverShare: en.signIn.neverShare,
    phoneInvalid: en.signIn.phoneInvalid,
    phoneVerified: en.post.place.verified,
    network: en.errors.network,
    unknown: en.errors.unknown,
    verify: { ...en.account.data.verify, neverShare: en.signIn.neverShare, network: en.errors.network, unknown: en.errors.unknown },
  };
  const typed = {
    id: "01JDRAFT0000000000000000000",
    category: { slug: "cars", path: ["Vehicles", "Cars"] },
    ad_type: "sell",
    listing_id: null,
    step: 4,
    values: [],
    photos: [],
    photo_rules: { min: 1, max: 10 },
    missing: ["place"],
    details: null,
    place: null,
    contact: null,
    progress: { step: "place", data: { district: "kandy", city: "peradeniya", phones: [], whatsapp: false }, saved_at: "2026-12-09T10:00:00Z" },
    created_at: null,
    schedule: { at: null, failed: null },
    updated_at: null,
  } as Draft;

  it("starts the step from what was chosen on another device, and says nothing about saving before a change", () => {
    const markup = renderToStaticMarkup(
      <PlaceContactForm locale="en" draft={typed} districts={[{ slug: "colombo", name: "Colombo" }, { slug: "kandy", name: "Kandy" }]} phones={[]} t={placeText} />,
    );

    expect(markup).toContain('<option value="kandy" selected="">Kandy</option>');
    expect(markup).toMatch(/<p aria-live="polite" class="[^"]*"><\/p>/);
  });

  it("has the saving words in every language", () => {
    for (const lang of ["en", "si", "ta"] as const) {
      const words = getDictionary(lang).post.autosave;
      expect([words.saving, words.saved, words.failed].every((w) => w.trim() !== "")).toBe(true);
      expect(getDictionary(lang).post.draftSaved).toContain("{time}");
    }
  });
});
