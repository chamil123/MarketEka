import type { Metadata } from "next";
import { GoogleReturn } from "@/components/auth/GoogleReturn";
import { Card } from "@/components/ui/Card";
import { getDictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";

export async function generateMetadata({ params }: PageProps<"/[lang]/sign-in/google">): Promise<Metadata> {
  return pageMetadata(params, "/sign-in/google", (lang) => getDictionary(lang).signIn.googleReturn.title, { robots: { index: false, follow: false } });
}

/**
 * Where Google sends the browser back after "Continue with Google" (K-1-12): one per language, as
 * registered with Google. The page is static; the answer in its address is handed to the API in
 * the browser.
 */
export default async function GoogleReturnPage({ params }: PageProps<"/[lang]/sign-in/google">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);

  return (
    <section className="mx-auto max-w-md space-y-4">
      <h1 className="text-2xl font-bold">{t.signIn.googleReturn.title}</h1>
      <Card>
        <GoogleReturn locale={lang} t={{ ...t.signIn.googleReturn, network: t.errors.network }} />
      </Card>
    </section>
  );
}
