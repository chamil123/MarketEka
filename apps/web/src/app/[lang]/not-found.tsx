import { lang } from "next/root-params";
import { ButtonLink } from "@/components/ui/Button";
import { EmptyState } from "@/components/ui/Feedback";
import { DEFAULT_LOCALE, isLocale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { localePath } from "@/i18n/paths";

/**
 * "Page not found", in the page's language: an ad, a draft or a page that does not exist. The
 * language comes from the root parameter (next/root-params), as not-found pages get no params.
 */
export default async function NotFound() {
  const value = await lang();
  const locale = isLocale(value) ? value : DEFAULT_LOCALE;
  const t = getDictionary(locale);

  return (
    <EmptyState
      icon="search"
      title={t.notFound.title}
      action={
        <ButtonLink href={localePath(locale)} variant="secondary">
          {t.notFound.back}
        </ButtonLink>
      }
    />
  );
}
