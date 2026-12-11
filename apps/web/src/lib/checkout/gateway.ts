import type { GatewayCheckout } from "@/lib/api/orders";

/**
 * Takes the member's browser to the payment gateway's page (K-6-07): the API's `fields` posted to
 * its `url` in a form made for the purpose, as the gateway asks. The card is typed there, never on
 * Marketeka; the gateway sends the member back to the order page. Only https addresses are
 * followed, and only to the pages the site's form-action policy lists.
 */
export function goToGateway(checkout: GatewayCheckout, page: Document = document): boolean {
  let target: URL;
  try {
    target = new URL(checkout.url);
  } catch {
    return false;
  }
  if (target.protocol !== "https:") return false;

  if (checkout.method === "GET") {
    for (const [name, value] of Object.entries(checkout.fields)) target.searchParams.set(name, value);
    page.defaultView?.location.assign(target.toString());
    return true;
  }

  const form = page.createElement("form");
  form.method = "post";
  form.action = target.toString();
  form.hidden = true;
  for (const [name, value] of Object.entries(checkout.fields)) {
    const input = page.createElement("input");
    input.type = "hidden";
    input.name = name;
    input.value = value;
    form.appendChild(input);
  }
  page.body.appendChild(form);
  form.submit();

  return true;
}

/**
 * A key made once on this device for one choice, sent again on every retry: the API gives the same
 * order for the same key, so a second tap or a lost answer never buys twice.
 */
export function orderKey(random: () => string = () => crypto.randomUUID()): string {
  return `web-${random().replace(/[^A-Za-z0-9_-]/g, "")}`.slice(0, 64);
}
