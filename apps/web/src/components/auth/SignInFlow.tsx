"use client";

import { useEffect, useMemo, useRef, useState, type ReactNode } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { TextField } from "@/components/ui/Field";
import { Stepper } from "@/components/ui/Stepper";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { browserApi } from "@/lib/api/browser";
import { describeFailure, type Failure } from "@/lib/api/errors";
import { formatCountdown, secondsUntil } from "@/lib/auth/countdown";
import { parseEmail } from "@/lib/auth/email";
import { codeDigits, parseMobile } from "@/lib/auth/phone";
import { afterSignInPath, safeNextPath } from "@/lib/auth/redirect";
import { BotCheck, type BotCheckHandle } from "./BotCheck";

export type SignInText = Pick<Dictionary, "signIn" | "errors" | "common">;

/** Ways in the site offers now (GET /meta switches): email codes, and Google (K-1-12). */
export type SignInMethods = { email: boolean; google: boolean };

type Method = "phone" | "email";

/** A code that was sent: where, how, and when the next one may be asked for. */
type Sent = {
  method: Method;
  /** What the API is sent back: +94771234567 or the address. */
  key: string;
  /** As the API shows it: 077 123 4567, or the address. */
  shown: string;
  channel: string;
  resendAt: number;
  expiresIn: number;
};

const CODE_LENGTH = 6;

/** Only Google's own sign-in page, whatever the answer says. */
const GOOGLE_PAGE = "https://accounts.google.com/";

/**
 * Sign-in by a one-time code (ACC-01, 09 §6): the number, then the code.
 * - The code goes by WhatsApp; "Send by SMS instead" appears when the wait is over (30 s, then 60 s, then 5 min).
 * - Without a Sri Lankan number, by a code to an email address instead (ACC-03, K-1-12), while that switch is on.
 * - "Continue with Google" while Google sign-in is on (ACC-02, K-1-12): Google's page, then back to /sign-in/google.
 * - The API's messages are in the page's language and say what to do (three tries, then a 10-minute wait).
 * - The page warns, where the risk is, that Marketeka never asks for the code (BR11).
 * - Afterwards it goes to `?next=` when that is a path on this site, or to the account page.
 */
export function SignInFlow({ locale, t, botSiteKey, methods }: { locale: Locale; t: SignInText; botSiteKey?: string; methods: SignInMethods }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const toast = useToast();

  const [method, setMethod] = useState<Method>("phone");
  const [typed, setTyped] = useState("");
  const [typedEmail, setTypedEmail] = useState("");
  const [code, setCode] = useState("");
  const [sent, setSent] = useState<Sent | null>(null);
  const [failure, setFailure] = useState<Failure | null>(null);
  const [busy, setBusy] = useState(false);
  const [botToken, setBotToken] = useState<string | null>(null);

  const bot = useRef<BotCheckHandle>(null);
  const phoneInput = useRef<HTMLInputElement>(null);
  const emailInput = useRef<HTMLInputElement>(null);
  const codeInput = useRef<HTMLInputElement>(null);

  const waitingForBot = Boolean(botSiteKey) && botToken === null;
  const sentAt = sent?.resendAt;

  useEffect(() => {
    if (sentAt) codeInput.current?.focus();
  }, [sentAt]);

  async function sendCode(channel?: "sms") {
    if ((sent?.method ?? method) === "email") {
      await sendEmailCode();
      return;
    }
    const mobile = parseMobile(sent ? sent.key : typed);
    if (!mobile) {
      setFailure({ code: "invalid_phone", message: t.signIn.phoneInvalid, field: "phone" });
      phoneInput.current?.focus();
      return;
    }

    setBusy(true);
    setFailure(null);
    try {
      const { data, error } = await api.POST("/auth/otp", {
        body: { phone: mobile.e164, channel: channel ?? null, bot_token: botToken },
      });

      if (data) {
        if (sent) toast(t.signIn.codeResent, "success");
        setSent({
          method: "phone",
          key: mobile.e164,
          shown: data.data.phone,
          channel: data.data.channel,
          resendAt: Date.now() + data.data.resend_in * 1000,
          expiresIn: data.data.expires_in,
        });
        setCode("");
      } else {
        const problem = describeFailure(error, t.errors.unknown, ["phone"]);
        setFailure(problem);
        if (problem.retryAfter && sent) setSent({ ...sent, resendAt: Date.now() + problem.retryAfter * 1000 });
        if (problem.field) phoneInput.current?.focus();
      }
    } catch {
      setFailure({ code: "network", message: t.errors.network });
    } finally {
      setBusy(false);
      bot.current?.reset();
    }
  }

  async function sendEmailCode() {
    const email = parseEmail(sent ? sent.key : typedEmail);
    if (!email) {
      setFailure({ code: "invalid_email", message: t.signIn.emailInvalid, field: "email" });
      emailInput.current?.focus();
      return;
    }

    setBusy(true);
    setFailure(null);
    try {
      const { data, error } = await api.POST("/auth/email", { body: { email, bot_token: botToken } });

      if (data) {
        if (sent) toast(t.signIn.codeResent, "success");
        setSent({
          method: "email",
          key: data.data.email,
          shown: data.data.email,
          channel: "email",
          resendAt: Date.now() + data.data.resend_in * 1000,
          expiresIn: data.data.expires_in,
        });
        setCode("");
      } else {
        const problem = describeFailure(error, t.errors.unknown, ["email"]);
        setFailure(problem);
        if (problem.retryAfter && sent) setSent({ ...sent, resendAt: Date.now() + problem.retryAfter * 1000 });
        if (problem.field) emailInput.current?.focus();
      }
    } catch {
      setFailure({ code: "network", message: t.errors.network });
    } finally {
      setBusy(false);
      bot.current?.reset();
    }
  }

  async function verify(value: string) {
    if (!sent) return;
    if (value.length !== CODE_LENGTH) {
      setFailure({ code: "invalid_code", message: t.signIn.codeInvalid, field: "code" });
      codeInput.current?.focus();
      return;
    }

    setBusy(true);
    setFailure(null);
    try {
      const { data, error } =
        sent.method === "email"
          ? await api.POST("/auth/email/verify", { body: { email: sent.key, code: value } })
          : await api.POST("/auth/otp/verify", { body: { phone: sent.key, code: value } });

      if (data) {
        // A full page load, so every part of the site sees the new session. Stays busy until then.
        window.location.assign(afterSignInPath(new URLSearchParams(window.location.search).get("next"), locale, data.data.pending_documents));
        return;
      }
      const problem = describeFailure(error, t.errors.unknown, ["code"]);
      setFailure(problem);
      if (problem.field) codeInput.current?.focus();
    } catch {
      setFailure({ code: "network", message: t.errors.network });
    }
    setBusy(false);
  }

  /** Google's page, with the way back kept by the API in this browser's session. */
  async function continueWithGoogle() {
    setBusy(true);
    setFailure(null);
    try {
      const next = new URLSearchParams(window.location.search).get("next");
      const { data, error } = await api.POST("/auth/google/start", { body: { next: next ? safeNextPath(next, locale) : null } });
      if (data && data.data.url.startsWith(GOOGLE_PAGE)) {
        window.location.assign(data.data.url);
        return;
      }
      setFailure(describeFailure(error, t.errors.unknown));
    } catch {
      setFailure({ code: "network", message: t.errors.network });
    }
    setBusy(false);
  }

  function startAgain() {
    setSent(null);
    setCode("");
    setFailure(null);
  }

  function switchTo(next: Method) {
    setMethod(next);
    setFailure(null);
  }

  const general = failure && !failure.field ? failure.message : null;
  const fieldError = (name: string) => (failure?.field === name ? failure.message : undefined);
  const byEmail = (sent?.method ?? method) === "email";
  const botCheck = botSiteKey ? (
    <BotCheck
      ref={bot}
      siteKey={botSiteKey}
      label={t.signIn.botCheck}
      onToken={setBotToken}
      onError={() => setFailure({ code: "bot_check_unavailable", message: t.errors.network })}
    />
  ) : null;

  return (
    <div className="space-y-5">
      <Stepper
        label={t.signIn.steps.label}
        steps={[byEmail ? t.signIn.steps.email : t.signIn.steps.phone, t.signIn.steps.code]}
        current={sent ? 2 : 1}
        stepOf={fill(t.common.stepOf, { n: sent ? 2 : 1, total: 2 })}
      />

      {general ? (
        <Banner tone="danger" role="alert">
          {general}
        </Banner>
      ) : null}

      {sent ? (
        <>
          <p>
            {sent.method === "email"
              ? fill(t.signIn.sentByEmail, { email: sent.shown })
              : fill(sent.channel === "sms" ? t.signIn.sentBySms : t.signIn.sentByWhatsApp, { phone: sent.shown })}
          </p>
          <form
            noValidate
            className="space-y-4"
            onSubmit={(event) => {
              event.preventDefault();
              void verify(code);
            }}
          >
            <TextField
              ref={codeInput}
              id="sign-in-code"
              name="code"
              label={t.signIn.codeLabel}
              hint={fill(t.signIn.codeHint, { minutes: Math.round(sent.expiresIn / 60) })}
              error={fieldError("code")}
              inputMode="numeric"
              autoComplete="one-time-code"
              pattern="[0-9]*"
              maxLength={CODE_LENGTH}
              value={code}
              disabled={busy}
              className="font-mono tracking-[0.4em]"
              onChange={(event) => {
                const digits = codeDigits(event.target.value, CODE_LENGTH);
                setCode(digits);
                // A code filled in by the phone (one-time-code) signs in without another tap.
                if (digits.length === CODE_LENGTH && digits !== code && !busy) void verify(digits);
              }}
            />
            <Banner tone="caution">{sent.method === "email" ? t.signIn.neverShareEmail : t.signIn.neverShare}</Banner>
            <Button type="submit" size="lg" block busy={busy}>
              {busy ? t.signIn.verifying : t.signIn.verify}
            </Button>
          </form>

          <Resend
            key={sent.resendAt}
            resendAt={sent.resendAt}
            t={t.signIn}
            disabled={busy || waitingForBot}
            smsInstead={sent.method === "phone" && sent.channel !== "sms"}
            onResend={(channel) => void sendCode(channel ?? (sent.channel === "sms" ? "sms" : undefined))}
            botCheck={botCheck}
          />

          <Button variant="ghost" onClick={startAgain} disabled={busy}>
            {sent.method === "email" ? t.signIn.changeEmail : t.signIn.changeNumber}
          </Button>
        </>
      ) : (
        <>
          {method === "email" ? (
            <form
              noValidate
              className="space-y-4"
              onSubmit={(event) => {
                event.preventDefault();
                void sendEmailCode();
              }}
            >
              <p>{t.signIn.emailIntro}</p>
              <TextField
                ref={emailInput}
                id="sign-in-email"
                name="email"
                type="email"
                inputMode="email"
                autoComplete="email"
                label={t.signIn.emailLabel}
                hint={t.signIn.emailHint}
                error={fieldError("email")}
                value={typedEmail}
                disabled={busy}
                onChange={(event) => setTypedEmail(event.target.value)}
              />
              {botCheck}
              <Button type="submit" size="lg" block busy={busy} disabled={waitingForBot}>
                {busy ? t.signIn.sending : t.signIn.send}
              </Button>
            </form>
          ) : (
            <form
              noValidate
              className="space-y-4"
              onSubmit={(event) => {
                event.preventDefault();
                void sendCode();
              }}
            >
              <p>{t.signIn.intro}</p>
              <TextField
                ref={phoneInput}
                id="sign-in-phone"
                name="phone"
                type="tel"
                inputMode="tel"
                autoComplete="tel-national"
                label={t.signIn.phoneLabel}
                hint={t.signIn.phoneHint}
                error={fieldError("phone")}
                value={typed}
                disabled={busy}
                onChange={(event) => setTyped(event.target.value)}
              />
              {botCheck}
              <Button type="submit" size="lg" block busy={busy} disabled={waitingForBot}>
                {busy ? t.signIn.sending : t.signIn.send}
              </Button>
            </form>
          )}

          {methods.email ? (
            <Button variant="ghost" block disabled={busy} onClick={() => switchTo(method === "email" ? "phone" : "email")}>
              {method === "email" ? t.signIn.usePhone : t.signIn.useEmail}
            </Button>
          ) : null}

          {methods.google ? (
            <div className="space-y-3">
              <p className="flex items-center gap-3 text-sm text-muted" aria-hidden="true">
                <span className="h-px flex-1 bg-line" />
                {t.signIn.or}
                <span className="h-px flex-1 bg-line" />
              </p>
              <Button variant="secondary" size="lg" block busy={busy} onClick={() => void continueWithGoogle()}>
                {busy ? t.signIn.googleOpening : t.signIn.google}
              </Button>
            </div>
          ) : null}
        </>
      )}
    </div>
  );
}

/** The wait before another code, then the choice of sending again or, for a phone, by SMS. */
function Resend({
  resendAt,
  t,
  disabled,
  smsInstead,
  onResend,
  botCheck,
}: {
  resendAt: number;
  t: SignInText["signIn"];
  disabled: boolean;
  smsInstead: boolean;
  onResend: (channel?: "sms") => void;
  botCheck: ReactNode;
}) {
  const [now, setNow] = useState(() => Date.now());
  const left = secondsUntil(resendAt, now);

  useEffect(() => {
    const timer = window.setInterval(() => {
      const time = Date.now();
      setNow(time);
      if (time >= resendAt) window.clearInterval(timer);
    }, 1000);
    return () => window.clearInterval(timer);
  }, [resendAt]);

  if (left > 0) {
    return <p className="text-muted">{fill(t.resendIn, { time: formatCountdown(left) })}</p>;
  }

  return (
    <div className="space-y-3">
      {botCheck}
      <div className="flex flex-col gap-2 sm:flex-row">
        <Button variant="secondary" disabled={disabled} onClick={() => onResend()}>
          {t.resend}
        </Button>
        {smsInstead ? (
          <Button variant="secondary" disabled={disabled} onClick={() => onResend("sms")}>
            {t.sendBySms}
          </Button>
        ) : null}
      </div>
    </div>
  );
}
