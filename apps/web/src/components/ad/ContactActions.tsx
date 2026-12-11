"use client";

import { useRouter } from "next/navigation";
import { useMemo, useRef, useState } from "react";
import { BotCheck, type BotCheckHandle } from "@/components/auth/BotCheck";
import { Button } from "@/components/ui/Button";
import { cx } from "@/components/ui/cx";
import { TextAreaField } from "@/components/ui/Field";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { localePath } from "@/i18n/paths";
import { browserApi } from "@/lib/api/browser";
import { isApiError } from "@/lib/api/errors";
import { signInPath } from "@/lib/auth/redirect";
import { newKey } from "@/lib/chat/key";

type Text = Dictionary["ad"] & { network: string; unknown: string };
type Kind = "phone" | "whatsapp";
type Phone = { number: string; e164: string };

const button = "inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-xl border px-3 font-semibold transition-colors duration-150";

/**
 * The fixed contact bar of an ad page (09 §5.4, K-4-03): only the ways the seller offers. "Call"
 * shows the number after one tap, and WhatsApp gives its link; both go through the API, which
 * counts and logs them. A guest is asked to prove they are not a robot only when the API says so
 * (it does not when the visitor is signed in).
 *
 * WhatsApp opens with a message naming the ad, ready to send in the buyer's language (the API
 * writes it, K-4-04). Beside "Open WhatsApp", one line says that Marketeka cannot warn them there.
 *
 * "Chat" (K-4-01) opens a short message box, with "Is it still available?" ready to send, and
 * starts the conversation; the buyer's number stays private. Then the conversation opens. A guest
 * is sent to sign in first and comes back to the ad (the page is cached for everyone, so it does
 * not know who is looking until the API answers).
 */
export function ContactActions({ locale, adId, contact, botSiteKey, t }: { locale: Locale; adId: string; contact: { chat: boolean; phone: boolean; whatsapp: boolean }; botSiteKey?: string; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const [phones, setPhones] = useState<Phone[] | null>(null);
  const [whatsapp, setWhatsapp] = useState<string | null>(null);
  const [writing, setWriting] = useState(false);
  const [message, setMessage] = useState(t.chatStarter);
  const [busy, setBusy] = useState<Kind | "chat" | null>(null);
  const [problem, setProblem] = useState<string | null>(null);
  const [needBot, setNeedBot] = useState<Kind | null>(null);
  const bot = useRef<BotCheckHandle>(null);
  // The first message's key (K-4-02): the same for every try, so a retry after a lost answer
  // does not send it twice.
  const chatKey = useRef<string | null>(null);

  async function reveal(kind: Kind, botToken: string | null = null) {
    setBusy(kind);
    setProblem(null);
    try {
      const { data, error } = await api.POST("/ads/{id}/contact", { params: { path: { id: adId } }, body: { kind, bot_token: botToken } });
      if (data) {
        setNeedBot(null);
        if (kind === "phone") setPhones(data.data.phones);
        else setWhatsapp(data.data.whatsapp);
      } else if (isApiError(error) && error.error.code === "bot_check_failed" && botSiteKey) {
        // Each token works once: a new one for the next tap.
        bot.current?.reset();
        setNeedBot(kind);
      } else {
        setProblem(isApiError(error) ? error.error.message : t.unknown);
      }
    } catch {
      setProblem(t.network);
    }
    setBusy(null);
  }

  async function startChat() {
    setBusy("chat");
    setProblem(null);
    try {
      chatKey.current ??= newKey();
      const { data, error, response } = await api.POST("/conversations", { body: { ad: adId, body: message, client_key: chatKey.current } });
      if (data) {
        router.push(localePath(locale, `/messages/${data.data.id}`));
        return;
      }
      if (response.status === 401) {
        router.push(signInPath(locale, window.location.pathname));
        return;
      }
      setProblem(isApiError(error) ? error.error.message : t.unknown);
    } catch {
      setProblem(t.network);
    }
    setBusy(null);
  }

  return (
    // Where it sits (a bar over the foot of a phone's screen, a side panel on wide screens) is the
    // ad page's own, drawn on the server around it (AdView).
    <div className="space-y-2">
      {needBot && botSiteKey ? (
        <div className="space-y-1">
          <p className="text-sm">{t.botCheck}</p>
          <BotCheck
            ref={bot}
            siteKey={botSiteKey}
            action="reveal"
            label={t.botCheck}
            onToken={(token) => {
              if (token && needBot) void reveal(needBot, token);
            }}
            onError={() => setProblem(t.network)}
          />
        </div>
      ) : null}

      {writing ? (
        <form
          className="space-y-2"
          onSubmit={(event) => {
            event.preventDefault();
            if (message.trim() !== "") void startChat();
          }}
        >
          <TextAreaField id="chat-start" label={t.chatLabel} hint={t.chatPrivate} value={message} onChange={(event) => setMessage(event.target.value)} rows={2} className="min-h-20" />
          <div className="flex gap-2">
            <Button type="submit" busy={busy === "chat"} disabled={message.trim() === ""} className="flex-1">
              {busy === "chat" ? t.chatSending : t.chatSend}
            </Button>
            <Button type="button" variant="ghost" onClick={() => setWriting(false)} disabled={busy === "chat"}>
              {t.chatCancel}
            </Button>
          </div>
        </form>
      ) : null}

      {problem ? (
        <p className="text-sm text-danger" role="alert">
          {problem}
        </p>
      ) : null}

      <div className="flex flex-wrap gap-2 lg:flex-col" aria-live="polite">
        {contact.chat && !writing ? (
          <button type="button" disabled={busy !== null} onClick={() => setWriting(true)} className={cx(button, "border-primary text-primary hover:bg-primary-soft")}>
            <Icon name="chat" />
            {t.chat}
          </button>
        ) : null}

        {contact.phone ? (
          phones ? (
            phones.map((phone) => (
              <a key={phone.e164} href={`tel:${phone.e164}`} className={cx(button, "border-primary bg-primary text-on-primary shadow-card hover:bg-primary-hover")}>
                <Icon name="phone" />
                {fill(t.callNumber, { number: phone.number })}
              </a>
            ))
          ) : (
            <button type="button" disabled={busy !== null} onClick={() => void reveal("phone")} className={cx(button, "border-primary bg-primary text-on-primary shadow-card hover:bg-primary-hover")}>
              <Icon name="phone" />
              {busy === "phone" ? t.revealing : t.call}
            </button>
          )
        ) : null}

        {contact.whatsapp ? (
          whatsapp ? (
            <a href={whatsapp} target="_blank" rel="noopener noreferrer" className={cx(button, "border-field hover:bg-surface")}>
              <Icon name="phone" />
              {t.openWhatsapp}
            </a>
          ) : (
            <button type="button" disabled={busy !== null} onClick={() => void reveal("whatsapp")} className={cx(button, "border-field hover:bg-surface")}>
              <Icon name="phone" />
              {busy === "whatsapp" ? t.revealing : t.whatsapp}
            </button>
          )
        ) : null}
      </div>

      <ContactSafety phone={phones !== null} whatsapp={whatsapp !== null} t={t} />
    </div>
  );
}

/**
 * The one line under the contact bar once a number or WhatsApp is shown: on WhatsApp we cannot
 * warn them as chat does (K-4-05), so it says so; it covers paying first as well.
 */
export function ContactSafety({ phone, whatsapp, t }: { phone: boolean; whatsapp: boolean; t: Pick<Dictionary["ad"], "callSafety" | "whatsappSafety"> }) {
  if (!phone && !whatsapp) return null;
  return <p className="text-center text-xs text-muted">{whatsapp ? t.whatsappSafety : t.callSafety}</p>;
}
