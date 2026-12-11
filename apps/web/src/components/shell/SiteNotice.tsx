import { Banner } from "@/components/ui/Banner";
import type { Locale } from "@/i18n/config";
import { getSiteMeta } from "@/lib/api/meta";

/**
 * The notice staff set in the back office (Settings, K-1-23), at the top of every page. The text
 * is cached for everyone, so this renders into the static shell and costs no API call per visit.
 */
export async function SiteNotice({ locale }: { locale: Locale }) {
  const { notice } = await getSiteMeta(locale);
  if (!notice) return null;

  return (
    <div className="mx-auto w-full max-w-6xl px-4 pt-3">
      <Banner tone="info">{notice}</Banner>
    </div>
  );
}
