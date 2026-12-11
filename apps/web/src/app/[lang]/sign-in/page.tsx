import type { Metadata } from "next";
import { SignInFlow } from "@/components/auth/SignInFlow";
import { Card } from "@/components/ui/Card";
import { getDictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { getSiteMeta } from "@/lib/api/meta";

export async function generateMetadata({ params }: PageProps<"/[lang]/sign-in">): Promise<Metadata> {
  return pageMetadata(params, "/sign-in", (lang) => getDictionary(lang).signIn.title, { robots: { index: false, follow: true } });
}

/**
 * Sign in by a code to a mobile number (K-1-11, ACC-01), or to an email address, or with Google
 * (K-1-12, ACC-02, ACC-03) while their switches are on. The page is static, with the switches drawn
 * in from GET /meta (cached a minute); the flow runs in the browser against the API with the
 * visitor's own session cookie. Email stays offered unless the switch says off; Google only when
 * it says on.
 */
export default async function SignInPage({ params }: PageProps<"/[lang]/sign-in">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);
  const { features } = await getSiteMeta(lang);

  return (
    <section className="mx-auto max-w-md space-y-4">
      <h1 className="text-2xl font-bold">{t.signIn.title}</h1>
      <Card>
        <SignInFlow
          locale={lang}
          t={{ signIn: t.signIn, errors: t.errors, common: t.common }}
          botSiteKey={process.env.NEXT_PUBLIC_TURNSTILE_SITE_KEY || undefined}
          methods={{ email: features.otp_email !== false, google: features.google_sign_in === true }}
        />
      </Card>
    </section>
  );
}
