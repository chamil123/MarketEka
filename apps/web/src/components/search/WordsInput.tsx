"use client";

import { useRouter } from "next/navigation";
import { useEffect, useId, useMemo, useState, type ChangeEvent, type KeyboardEvent } from "react";
import { cx } from "@/components/ui/cx";
import { TextField } from "@/components/ui/Field";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import { browserApi } from "@/lib/api/browser";
import type { SearchSuggestion } from "@/lib/api/search";
import type { Address } from "@/lib/search/address";
import { moveActive, suggestionHref } from "@/lib/search/suggest";

const DELAY_MS = 200;
const MIN_LENGTH = 2;

/**
 * The search box's words, with suggestions as the buyer types (K-3-09): a combobox (WAI-ARIA
 * 1.2). Up and down move through the list, Enter opens the one chosen, Escape closes it; Enter
 * with none chosen sends the form as typed. Without scripts it is the form's plain text box.
 *
 * Suggestions are asked for only once the buyer types, after a short pause, and a newer word
 * cancels the request for an older one.
 *
 * `hero`: the home page's look, a bare box inside SearchBox's pill, its label read out but shown
 * as the box's placeholder.
 */
export function WordsInput({
  id,
  locale,
  label,
  listLabel,
  defaultValue,
  address,
  hero = false,
}: {
  id: string;
  locale: Locale;
  label: string;
  listLabel: string;
  defaultValue: string;
  address: Address;
  hero?: boolean;
}) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const listId = useId();
  const [value, setValue] = useState(defaultValue);
  const [typed, setTyped] = useState(false);
  const [items, setItems] = useState<SearchSuggestion[]>([]);
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(-1);

  useEffect(() => {
    if (!typed) return;
    const q = value.trim();
    if (q.length < MIN_LENGTH) {
      setItems([]);
      return;
    }
    const controller = new AbortController();
    const timer = window.setTimeout(async () => {
      try {
        const { data } = await api.GET("/search/suggest", { params: { query: { q } }, signal: controller.signal });
        if (data) {
          setItems(data.data);
          setActive(-1);
          setOpen(true);
        }
      } catch {
        // A newer word replaced this one, or the network failed: the box still searches as typed.
      }
    }, DELAY_MS);

    return () => {
      controller.abort();
      window.clearTimeout(timer);
    };
  }, [api, value, typed]);

  const showing = open && items.length > 0;

  function go(suggestion: SearchSuggestion) {
    setOpen(false);
    router.push(suggestionHref(locale, address, suggestion.target));
  }

  function onKeyDown(event: KeyboardEvent<HTMLInputElement>) {
    if (event.key === "Escape") {
      setOpen(false);
      setActive(-1);
      return;
    }
    if (event.key === "ArrowDown" || event.key === "ArrowUp") {
      if (items.length === 0) return;
      event.preventDefault();
      setOpen(true);
      setActive((current) => moveActive(showing ? current : -1, event.key === "ArrowDown" ? 1 : -1, items.length));
      return;
    }
    if (event.key === "Enter" && showing && active >= 0) {
      event.preventDefault();
      go(items[active]);
    }
  }

  const box = {
    id,
    name: "q",
    type: "search",
    value,
    maxLength: 100,
    autoComplete: "off",
    enterKeyHint: "search",
    role: "combobox",
    "aria-autocomplete": "list",
    "aria-expanded": showing,
    "aria-controls": listId,
    "aria-activedescendant": showing && active >= 0 ? `${listId}-${active}` : undefined,
    onChange: (event: ChangeEvent<HTMLInputElement>) => {
      setValue(event.target.value);
      setTyped(true);
    },
    onKeyDown,
    onFocus: () => setOpen(true),
    onBlur: () => setOpen(false),
  } as const;

  return (
    <div className="relative text-fg">
      {hero ? (
        <>
          <label htmlFor={id} className="sr-only">
            {label}
          </label>
          <span className="pointer-events-none absolute inset-y-0 start-4 flex items-center text-muted">
            <Icon name="search" className="size-5.5" />
          </span>
          <input
            {...box}
            placeholder={label}
            className="block h-12 w-full rounded-full border-0 bg-transparent ps-12 pe-3 text-lg text-fg placeholder:text-muted focus-visible:outline-none md:h-14"
          />
        </>
      ) : (
        <TextField {...box} leading="search" label={label} />
      )}
      <ul
        id={listId}
        role="listbox"
        aria-label={listLabel}
        hidden={!showing}
        className={cx("absolute inset-x-0 top-full z-20 max-h-96 overflow-y-auto rounded-xl border border-line bg-bg py-1 shadow-overlay", hero ? "mt-3" : "mt-1.5")}
      >
        {items.map((suggestion, i) => (
          <li
            key={`${suggestion.kind}-${suggestion.label}-${suggestion.target.category ?? ""}`}
            id={`${listId}-${i}`}
            role="option"
            aria-selected={i === active}
            // Keep the focus in the box, so that the click is not lost to its blur.
            onMouseDown={(event) => event.preventDefault()}
            onClick={() => go(suggestion)}
            className={cx("flex min-h-11 cursor-pointer items-center gap-3 px-3 py-2", i === active ? "bg-surface" : "hover:bg-surface")}
          >
            <Icon name={suggestion.kind === "query" ? "search" : "chevronRight"} className="size-4 text-muted" />
            <span className="min-w-0">
              <span className="block truncate font-medium">{suggestion.label}</span>
              {suggestion.context.length > 0 ? <span className="block truncate text-sm text-muted">{suggestion.context.join(" › ")}</span> : null}
            </span>
          </li>
        ))}
      </ul>
    </div>
  );
}
