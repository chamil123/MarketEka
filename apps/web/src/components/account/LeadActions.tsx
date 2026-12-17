"use client";

import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { SelectField } from "@/components/ui/Field";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { browserApi } from "@/lib/api/browser";
import { LEAD_STATUSES, type Lead, type LeadStatus, type LeadTeammate } from "@/lib/api/leads";
import { describeFailure } from "@/lib/api/errors";

export type LeadsText = Dictionary["account"]["business"]["leads"] & { network: string; unknown: string };

/** "" in the select: the lead is given to no one. */
const NO_ONE = "";

/**
 * A lead's status and who answers it (K-5-04). The status: for whoever may change it (the owner
 * and managers, the person it is given to, or the agent whose ad it is while it is given to no
 * one). Who answers: for the owner and managers, from the team. One "Save" sends what changed.
 */
export function LeadActions({ locale, lead, team, canAssign, t }: { locale: Locale; lead: Lead; team: LeadTeammate[]; canAssign: boolean; t: LeadsText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const [status, setStatus] = useState<LeadStatus>(lead.status);
  const [assignee, setAssignee] = useState<string>(lead.assignee?.id ?? NO_ONE);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const name = lead.buyer ?? t.member;
  const changed = status !== lead.status || assignee !== (lead.assignee?.id ?? NO_ONE);

  if (!lead.can_change_status && !canAssign) return null;

  async function save() {
    setBusy(true);
    setError(null);
    try {
      const body = {
        ...(status !== lead.status ? { status } : {}),
        ...(assignee !== (lead.assignee?.id ?? NO_ONE) ? { assignee: assignee === NO_ONE ? null : assignee } : {}),
      };
      const { error: failure, response } = await api.PATCH("/me/business/leads/{id}", { params: { path: { id: lead.id } }, body });
      if (response.ok) {
        toast(t.saved, "success");
        router.refresh();
      } else {
        setError(describeFailure(failure, t.unknown, ["status", "assignee"]).message);
      }
    } catch {
      setError(t.network);
    }
    setBusy(false);
  }

  return (
    <form
      noValidate
      className="space-y-3"
      onSubmit={(event) => {
        event.preventDefault();
        if (!busy && changed) void save();
      }}
    >
      <div className="flex flex-wrap items-end gap-2">
        {lead.can_change_status ? (
          <div className="min-w-0 flex-1 basis-40">
            <SelectField id={`lead-status-${lead.id}`} label={fill(t.statusOf, { name })} value={status} onChange={(event) => setStatus(event.target.value as LeadStatus)}>
              {LEAD_STATUSES.map((value) => (
                <option key={value} value={value}>
                  {t.statuses[value]}
                </option>
              ))}
            </SelectField>
          </div>
        ) : null}
        {canAssign ? (
          <div className="min-w-0 flex-1 basis-40">
            <SelectField id={`lead-assignee-${lead.id}`} label={fill(t.assignOf, { name })} value={assignee} onChange={(event) => setAssignee(event.target.value)}>
              <option value={NO_ONE}>{t.noOne}</option>
              {team.map((member) => (
                <option key={member.id} value={member.id}>
                  {`${member.name ?? t.unnamed}${member.you ? ` (${t.you})` : ""} · ${member.role_label}`}
                </option>
              ))}
            </SelectField>
          </div>
        ) : null}
        {changed ? (
          <Button type="submit" busy={busy}>
            {busy ? t.saving : t.save}
          </Button>
        ) : null}
      </div>
      {error ? (
        <Banner tone="danger" role="alert">
          {error}
        </Banner>
      ) : null}
    </form>
  );
}
