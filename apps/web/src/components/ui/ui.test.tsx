import type { ReactElement } from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import { Badge } from "./Badge";
import { Banner } from "./Banner";
import { Button } from "./Button";
import { CheckboxField, SelectField, TextField } from "./Field";
import { Stepper } from "./Stepper";

const html = (node: ReactElement) => renderToStaticMarkup(node);

describe("design system: the accessibility rules of 09 §2", () => {
  it("ties every field to its label, hint and error", () => {
    const markup = html(<TextField id="phone" label="Mobile number" hint="Such as 077 123 4567." error="Enter a Sri Lankan mobile number." />);

    expect(markup).toContain('<label for="phone"');
    expect(markup).toContain('aria-describedby="phone-hint phone-error"');
    expect(markup).toContain('aria-invalid="true"');
    expect(markup).toContain('id="phone-error"');
  });

  it("leaves a valid field unmarked", () => {
    const markup = html(
      <SelectField id="lang" label="Language">
        <option>English</option>
      </SelectField>,
    );

    expect(markup).not.toContain("aria-invalid");
    expect(markup).not.toContain("aria-describedby");
  });

  it("keeps a badge inside its card, even with a word longer than the card", () => {
    const markup = html(<Badge tone="verified">தொலைபேசி சரிபார்க்கப்பட்டது</Badge>);

    expect(markup).toContain("max-w-full");
    expect(markup).toContain('<span class="min-w-0 [overflow-wrap:anywhere]">தொலைபேசி சரிபார்க்கப்பட்டது</span>');
  });

  it("never shows a badge's meaning by colour alone", () => {
    for (const tone of ["verified", "caution", "danger", "paid"] as const) {
      const markup = html(<Badge tone={tone}>Words</Badge>);
      expect(markup, tone).toContain("<svg");
      expect(markup, tone).toContain("Words");
    }
  });

  it("disables a busy button and says it is busy", () => {
    const markup = html(<Button busy>Sending…</Button>);

    expect(markup).toContain("disabled");
    expect(markup).toContain('aria-busy="true"');
    expect(markup).toContain('type="button"'); // never submits a form by accident
  });

  it("marks the current step in words and for screen readers", () => {
    const markup = html(<Stepper label="Signing in" steps={["Your number", "The code"]} current={2} stepOf="Step 2 of 2" />);

    expect(markup).toContain("Step 2 of 2");
    expect(markup.match(/aria-current="step"/g)).toHaveLength(1);
    expect(markup.indexOf('aria-current="step"')).toBeGreaterThan(markup.indexOf("Your number"));
  });

  it("ties a checkbox to its label, and never ticks it for the person", () => {
    const markup = html(<CheckboxField id="age" label="I am 18 or older." hint="Needed once." />);

    expect(markup).toContain('<label for="age"');
    expect(markup).toContain('type="checkbox"');
    expect(markup).toContain('aria-describedby="age-hint"');
    expect(markup).not.toContain("checked");
  });

  it("announces a banner only when asked to", () => {
    expect(html(<Banner>Notice</Banner>)).not.toContain("role=");
    expect(html(<Banner role="alert">Error</Banner>)).toContain('role="alert"');
  });
});
