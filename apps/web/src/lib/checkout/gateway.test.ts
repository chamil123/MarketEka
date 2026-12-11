import { describe, expect, it, vi } from "vitest";
import { goToGateway, orderKey } from "./gateway";

/** A stand-in for the browser's document: just what the checkout form needs. */
function fakePage() {
  type Node = { tag: string; children: Node[]; submit: () => void; appendChild: (child: Node) => void; [key: string]: unknown };
  const submit = vi.fn();
  const assign = vi.fn();
  const make = (tag: string): Node => {
    const node: Node = { tag, children: [], submit, appendChild: (child) => void node.children.push(child) };
    return node;
  };
  const body = make("body");
  const page = { createElement: make, body, defaultView: { location: { assign } } };

  return { page: page as unknown as Document, body, submit, assign };
}

const payhere = {
  method: "POST" as const,
  url: "https://sandbox.payhere.lk/pay/checkout",
  fields: { merchant_id: "1211149", order_id: "01M8ORDER", amount: "1500.00", currency: "LKR", hash: "ABC" },
};

describe("taking the member to the payment gateway (K-6-07)", () => {
  it("posts the API's fields to the gateway's page in a hidden form", () => {
    const { page, body, submit } = fakePage();

    expect(goToGateway(payhere, page)).toBe(true);
    const [form] = body.children;
    expect(form).toMatchObject({ tag: "form", method: "post", action: "https://sandbox.payhere.lk/pay/checkout", hidden: true });
    expect(form.children.map((input) => [input.type, input.name, input.value])).toEqual(Object.entries(payhere.fields).map(([name, value]) => ["hidden", name, value]));
    expect(submit).toHaveBeenCalledOnce();
  });

  it("goes by address when the gateway asks for GET", () => {
    const { page, assign, submit } = fakePage();

    expect(goToGateway({ method: "GET", url: "https://www.payhere.lk/pay/o123", fields: { lang: "si" } }, page)).toBe(true);
    expect(assign).toHaveBeenCalledWith("https://www.payhere.lk/pay/o123?lang=si");
    expect(submit).not.toHaveBeenCalled();
  });

  it("never follows an address that is not https", () => {
    const { page, submit, assign } = fakePage();

    expect(goToGateway({ ...payhere, url: "http://sandbox.payhere.lk/pay/checkout" }, page)).toBe(false);
    expect(goToGateway({ ...payhere, url: "javascript:alert(1)" }, page)).toBe(false);
    expect(goToGateway({ ...payhere, url: "not a url" }, page)).toBe(false);
    expect(submit).not.toHaveBeenCalled();
    expect(assign).not.toHaveBeenCalled();
  });

  it("makes order keys the API accepts", () => {
    const key = orderKey(() => "0b7f5c1e-3c1d-4c56-9a8e-1f2e3d4c5b6a");
    expect(key).toBe("web-0b7f5c1e-3c1d-4c56-9a8e-1f2e3d4c5b6a");
    expect(key).toMatch(/^[A-Za-z0-9_-]{16,64}$/);
    expect(orderKey()).not.toBe(orderKey());
    expect(orderKey(() => "x".repeat(100))).toHaveLength(64);
  });
});
