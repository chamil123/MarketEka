"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { Icon } from "@/components/ui/Icon";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { COMPARE_EVENT, type CompareItem, compareList, comparePath, saveCompare, toggleCompare } from "@/lib/member/compare";
import { deviceStorage } from "@/lib/member/viewed";

type Text = Dictionary["compare"];

/** The list on this device, read after the page is drawn and again whenever a button changes it. */
function useCompareList(): [CompareItem[], (list: CompareItem[]) => boolean] {
  const [list, setList] = useState<CompareItem[]>([]);

  useEffect(() => {
    const read = () => setList(compareList(deviceStorage()));
    read();
    window.addEventListener(COMPARE_EVENT, read);
    window.addEventListener("storage", read);
    return () => {
      window.removeEventListener(COMPARE_EVENT, read);
      window.removeEventListener("storage", read);
    };
  }, []);

  return [
    list,
    (next) => {
      const kept = saveCompare(deviceStorage(), next);
      if (kept) window.dispatchEvent(new Event(COMPARE_EVENT));
      return kept;
    },
  ];
}

/**
 * "Compare" on an ad page (K-5-15, BUY-02): puts the ad on the device's list of up to 3 ads of one
 * category, or takes it off. With two or more on the list, a link to the comparison shows beside
 * it. Nothing is sent to Marketeka: the list is the visitor's own.
 */
export function CompareButton({ id, category, locale, t }: { id: string; category: string; locale: Locale; t: Text }) {
  const [list, save] = useCompareList();
  const toast = useToast();
  const chosen = list.some((item) => item.id === id);

  function toggle() {
    const { list: next, change } = toggleCompare(list, { id, category });
    if (change !== "full" && !save(next)) {
      toast(t.notKept);
      return;
    }
    toast(t[change], change === "full" ? "info" : "success");
  }

  return (
    <>
      <button
        type="button"
        aria-pressed={chosen}
        onClick={toggle}
        className="inline-flex min-h-11 items-center gap-2 rounded-xl border border-line px-3 font-semibold transition-colors duration-150 hover:bg-surface"
      >
        <Icon name={chosen ? "check" : "plus"} className="size-5" />
        {chosen ? t.remove : t.add}
      </button>
      {list.length >= 2 ? (
        <Link href={comparePath(locale, list.map((item) => item.id))} className="inline-flex min-h-11 items-center px-1 font-semibold text-primary underline">
          {fill(t.see, { count: list.length })}
        </Link>
      ) : null}
    </>
  );
}

/**
 * The comparison page opened without ads in its address: the device's list decides. With ads on
 * it, the page is opened again with them; without, the words say how to choose some.
 */
export function CompareFromDevice({ locale, t }: { locale: Locale; t: Text }) {
  const router = useRouter();
  const [empty, setEmpty] = useState(false);

  useEffect(() => {
    const ids = compareList(deviceStorage()).map((item) => item.id);
    if (ids.length > 0) router.replace(comparePath(locale, ids));
    else setEmpty(true);
  }, [locale, router]);

  return empty ? <p className="text-muted">{t.empty}</p> : <p className="sr-only" aria-busy="true" />;
}

/** "Remove" under an ad of the comparison, and "Clear": the device's list and the page's address change together. */
export function CompareRemove({ ids, id, locale, label, children }: { ids: readonly string[]; id?: string; locale: Locale; label?: string; children: string }) {
  const router = useRouter();

  function remove() {
    const storage = deviceStorage();
    saveCompare(storage, id === undefined ? [] : compareList(storage).filter((item) => item.id !== id));
    window.dispatchEvent(new Event(COMPARE_EVENT));
    router.replace(comparePath(locale, id === undefined ? [] : ids.filter((kept) => kept !== id)));
  }

  return (
    <button type="button" onClick={remove} aria-label={label} className="inline-flex min-h-11 items-center text-sm text-primary underline">
      {children}
    </button>
  );
}
