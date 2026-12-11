import { afterEach, describe, expect, it, vi } from "vitest";
import { websiteKey } from "./public";

// The website's key for the API's per-address limits: the shared, cached reads of public pages
// come from this server's one address for every visitor.
describe("the website's key for the API's limits", () => {
  afterEach(() => {
    vi.unstubAllEnvs();
    vi.unstubAllGlobals();
  });

  it("is sent from the server when it is set", () => {
    vi.stubEnv("API_WEBSITE_KEY", "k".repeat(40));

    expect(websiteKey()).toEqual({ "X-Site-Key": "k".repeat(40) });
  });

  it("is left out when it is not set", () => {
    vi.stubEnv("API_WEBSITE_KEY", "");

    expect(websiteKey()).toEqual({});
  });

  it("is never read in a browser", () => {
    vi.stubEnv("API_WEBSITE_KEY", "k".repeat(40));
    vi.stubGlobal("window", {});

    expect(websiteKey()).toEqual({});
  });
});
