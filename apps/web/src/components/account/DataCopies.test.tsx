import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import { LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import type { DataRequest } from "@/lib/api/dataRequests";
import { CloseAccount } from "./CloseAccount";
import { copyLine, DataCopies, fileName } from "./DataCopies";
import { Reverify } from "./Reverify";

function texts(locale: (typeof LOCALES)[number]) {
  const t = getDictionary(locale);
  const errors = { network: t.errors.network, unknown: t.errors.unknown };
  const verify = { ...t.account.data.verify, neverShare: t.signIn.neverShare, ...errors };
  return { copy: { ...t.account.data.copy, verify, ...errors }, close: { ...t.account.data.close, verify, ...errors }, verify };
}

const ready: DataRequest = {
  id: "01JREADY00000000000000000A",
  type: "export",
  status: "done",
  ready: true,
  requested_at: "2026-12-06T04:00:00Z",
  completed_at: "2026-12-06T04:02:00Z",
  expires_at: "2026-12-13T04:02:00Z",
  bytes: 840_000,
  downloaded_at: null,
};
const preparing: DataRequest = { ...ready, id: "01JOPEN000000000000000000A", status: "open", ready: false, completed_at: null, expires_at: null, bytes: null };
const gone: DataRequest = { ...ready, id: "01JGONE000000000000000000A", ready: false, downloaded_at: "2026-12-07T10:00:00Z" };

describe("a copy of the member's data (K-4-18)", () => {
  it("says whether each copy is being prepared, ready with its size, or gone", () => {
    const { copy } = texts("en");
    expect(copyLine(preparing, "en", copy)).toBe(copy.preparing);
    expect(copyLine(ready, "en", copy)).toMatch(/^Ready: 820 KB\. You can download it until 13 Dec 2026/);
    expect(copyLine(gone, "en", copy)).toMatch(/^This copy could be downloaded until 13 Dec 2026/);
  });

  it("offers the download only for a ready copy, and no second copy while one is prepared", () => {
    const { copy } = texts("en");
    const html = renderToStaticMarkup(<DataCopies locale="en" initial={[ready, gone]} t={copy} />);
    expect(html.match(new RegExp(`>${copy.download}<`, "g"))).toHaveLength(1);
    expect(html).toContain(fill(copy.downloaded, { date: "7 Dec 2026" }));

    const waiting = renderToStaticMarkup(<DataCopies locale="en" initial={[preparing]} t={copy} />);
    expect(waiting).toContain(copy.preparing);
    expect(waiting).toMatch(new RegExp(`<button[^>]*disabled=""[^>]*>[^<]*${copy.ask}`));
  });

  it("says when no copy was asked for yet, in every language", () => {
    for (const locale of LOCALES) {
      const { copy } = texts(locale);
      const html = renderToStaticMarkup(<DataCopies locale={locale} initial={[]} t={copy} />);
      expect(html).toContain(copy.none);
      expect(html).toContain(copy.ask);
    }
  });

  it("names the file as the API does, or plainly when the browser cannot read it", () => {
    expect(fileName('attachment; filename="marketeka-data-2026-12-06.zip"')).toBe("marketeka-data-2026-12-06.zip");
    expect(fileName("attachment; filename=marketeka-data-2026-12-06.zip")).toBe("marketeka-data-2026-12-06.zip");
    expect(fileName(null)).toBe("marketeka-data.zip");
  });
});

describe("closing the account (K-4-18)", () => {
  it("warns that it is final and waits for the member to say they understand", () => {
    for (const locale of LOCALES) {
      const { close } = texts(locale);
      const html = renderToStaticMarkup(<CloseAccount locale={locale} t={close} />);
      expect(html).toContain(close.warning);
      expect(html).toContain(close.understand);
      expect(html).not.toMatch(/type="checkbox"[^>]*checked/);
      expect(html).toMatch(new RegExp(`<button[^>]*disabled=""[^>]*>[^<]*${close.start}`));
    }
  });
});

describe("confirming it is the member (K-4-18)", () => {
  it("explains why a code is sent before it asks for one", () => {
    const { verify } = texts("si");
    const html = renderToStaticMarkup(<Reverify locale="si" t={verify} onVerified={() => undefined} onCancel={() => undefined} />);
    expect(html).toContain(verify.title);
    expect(html).toContain(verify.intro);
    expect(html).toContain(verify.send);
    expect(html).not.toContain('autoComplete="one-time-code"');
  });
});
