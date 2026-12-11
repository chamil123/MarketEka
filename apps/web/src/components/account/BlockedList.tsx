"use client";

import { useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate } from "@/i18n/format";
import type { BlockedMember } from "@/lib/api/blocks";
import { browserApi } from "@/lib/api/browser";
import { describeFailure } from "@/lib/api/errors";

export type BlockedListText = Dictionary["account"]["blocked"] & { network: string; unknown: string };

/**
 * The members the member blocked (K-4-07), each with "Unblock" (DELETE /me/blocks/{id}). The one
 * unblocked is not told; their conversations open again unless they blocked this member too.
 */
export function BlockedList({ locale, initial, t }: { locale: Locale; initial: BlockedMember[]; t: BlockedListText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const toast = useToast();
  const [blocked, setBlocked] = useState(initial);
  const [busy, setBusy] = useState<string | null>(null);
  const [problem, setProblem] = useState<string | null>(null);

  async function unblock(id: string) {
    setBusy(id);
    setProblem(null);
    try {
      const { error, response } = await api.DELETE("/me/blocks/{id}", { params: { path: { id } } });
      if (response.ok) {
        setBlocked((list) => list.filter((member) => member.id !== id));
        toast(t.unblocked, "success");
      } else {
        setProblem(describeFailure(error, t.unknown).message);
      }
    } catch {
      setProblem(t.network);
    }
    setBusy(null);
  }

  if (blocked.length === 0) return <p className="text-muted">{t.none}</p>;

  return (
    <div className="space-y-3">
      {problem ? (
        <Banner tone="danger" role="alert">
          {problem}
        </Banner>
      ) : null}
      <ul className="divide-y divide-line">
        {blocked.map((member) => (
          <li key={member.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
            <div className="min-w-0">
              <p className="font-semibold">{member.name ?? (member.member_since ? fill(t.unnamed, { date: formatDate(member.member_since, locale) }) : "—")}</p>
              <p className="text-sm text-muted">{fill(t.blockedOn, { date: formatDate(member.blocked_at, locale) })}</p>
            </div>
            <Button variant="secondary" busy={busy === member.id} disabled={busy !== null} onClick={() => void unblock(member.id)}>
              {t.unblock}
            </Button>
          </li>
        ))}
      </ul>
    </div>
  );
}
