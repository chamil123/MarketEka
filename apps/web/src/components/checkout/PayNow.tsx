"use client";

import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import type { Locale } from "@/i18n/config";
import { browserApi } from "@/lib/api/browser";
import { isApiError } from "@/lib/api/errors";
import { goToGateway } from "@/lib/checkout/gateway";

type Text = { payNow: string; working: string; leaving: string; gatewayFailed: string; network: string; unknown: string };

/**
 * Pays an order still waiting for payment (K-6-07): after the member left the gateway's page, or a
 * try failed. The API gives the gateway's page again for the same order, so nothing is bought twice.
 */
export function PayNow({ locale, orderId, t }: { locale: Locale; orderId: string; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [leaving, setLeaving] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);

  async function pay() {
    setBusy(true);
    setProblem(null);
    try {
      const { data, error } = await api.POST("/me/orders/{id}/checkout", { params: { path: { id: orderId } } });
      if (data) {
        if (data.data === null) {
          router.refresh();
          setBusy(false);
          return;
        }
        setLeaving(true);
        if (goToGateway(data.data)) return;
        setLeaving(false);
        setProblem(t.gatewayFailed);
      } else {
        setProblem(isApiError(error) ? error.error.message : t.unknown);
      }
    } catch {
      setProblem(t.network);
    }
    setBusy(false);
  }

  return (
    <div className="space-y-2">
      {problem ? (
        <Banner tone="danger" role="alert">
          {problem}
        </Banner>
      ) : null}
      {leaving ? (
        <Banner tone="info" role="status">
          {t.leaving}
        </Banner>
      ) : null}
      <Button size="lg" block busy={busy} onClick={() => void pay()}>
        {busy ? t.working : t.payNow}
      </Button>
    </div>
  );
}
