import { EmptyState } from "@/components/ui/Feedback";
import type { IconName } from "@/components/ui/Icon";

/** A place in the navigation whose feature is not built yet: its title and what will be here. */
export function ComingSoon({ title, soon, text, icon }: { title: string; soon: string; text: string; icon: IconName }) {
  return (
    <section className="space-y-4">
      <h1 className="text-2xl font-bold">{title}</h1>
      <EmptyState icon={icon} title={soon}>
        {text}
      </EmptyState>
    </section>
  );
}
