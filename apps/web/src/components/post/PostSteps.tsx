import { Stepper } from "@/components/ui/Stepper";
import { POSTING_STEPS, viewEvent } from "@/lib/analytics/events";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";

/**
 * The five steps of posting (09 §5.5), with the current one marked. Showing a step is counted for
 * product analytics (K-4-25: where sellers give up), with the draft's category once there is one.
 */
export function PostSteps({ t, current, category }: { t: Dictionary; current: number; category?: string }) {
  const steps = [t.post.steps.what, t.post.steps.photos, t.post.steps.details, t.post.steps.place, t.post.steps.check];
  const step = POSTING_STEPS[current - 1];

  return (
    <>
      <Stepper label={t.post.steps.label} steps={steps} current={current} stepOf={fill(t.common.stepOf, { n: current, total: steps.length })} />
      {step ? <span hidden {...viewEvent("posting.step", { step, ...(category ? { category } : {}) })} /> : null}
    </>
  );
}
