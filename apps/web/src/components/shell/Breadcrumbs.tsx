import Link from "next/link";
import { Icon } from "@/components/ui/Icon";
import type { Crumb } from "@/lib/seo/crumbs";

/**
 * Where the page sits (K-3-15): links to the wider pages, then the page itself, not a link. The
 * same list is the page's BreadcrumbList, so what a search engine reads is what a person sees.
 * On a phone it scrolls sideways rather than wrapping onto many lines.
 */
export function Breadcrumbs({ crumbs, label }: { crumbs: Crumb[]; label: string }) {
  if (crumbs.length < 2) return null;
  const last = crumbs.length - 1;

  return (
    <nav aria-label={label} className="-mx-1 overflow-x-auto">
      <ol className="flex items-center gap-1 px-1 text-sm whitespace-nowrap text-muted">
        {crumbs.map((crumb, i) => (
          <li key={`${i}-${crumb.href}`} className="flex items-center gap-1">
            {i > 0 ? <Icon name="chevronRight" className="size-3.5" /> : null}
            {i < last ? (
              <Link href={crumb.href} className="inline-flex min-h-9 items-center underline hover:text-fg">
                {crumb.name}
              </Link>
            ) : (
              <span aria-current="page" className="max-w-[16rem] truncate">
                {crumb.name}
              </span>
            )}
          </li>
        ))}
      </ol>
    </nav>
  );
}
