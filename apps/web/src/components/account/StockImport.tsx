"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { SelectField, TextField } from "@/components/ui/Field";
import { Icon } from "@/components/ui/Icon";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatFileSize } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import { browserApi } from "@/lib/api/browser";
import { describeFailure } from "@/lib/api/errors";
import { templateCsv, type ImportColumn, type ImportColumns, type ImportJob } from "@/lib/api/imports";
import type { AdType } from "@/lib/api/posting";

export type StockImportText = Dictionary["account"]["business"]["imports"] & {
  adTypes: Dictionary["post"]["adTypes"];
  network: string;
  unknown: string;
};

/** A category one can post in, with its path for the list: "Vehicles › Cars". */
export type ImportCategory = { slug: string; name: string; adTypes: AdType[] };

/**
 * The stock file's two steps (K-5-06, LST-12; 09 §5.10): choose the category and kind of ad (and
 * see its columns, with a template to download), then upload the file and see every row checked.
 * Nothing is made until "Make n drafts": then each right row becomes a draft of the member's, to
 * finish with photos in the posting wizard.
 */
export function StockImport({ categories, locale, t, initial }: { categories: ImportCategory[]; locale: Locale; t: StockImportText; initial?: ImportJob }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const [category, setCategory] = useState(initial?.category.slug ?? "");
  const chosen = categories.find((item) => item.slug === category);
  const [adType, setAdType] = useState<AdType>(initial?.ad_type ?? "sell");
  const kind = chosen && !chosen.adTypes.includes(adType) ? (chosen.adTypes[0] ?? "sell") : adType;
  const [columns, setColumns] = useState<ImportColumns | null>(null);
  const [failure, setFailure] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [job, setJob] = useState<ImportJob | null>(initial ?? null);

  useEffect(() => {
    if (!category) return;
    let current = true;
    api
      .GET("/me/business/imports/columns", { params: { query: { category, ad_type: kind } } })
      .then(({ data, error }) => {
        if (!current) return;
        setColumns(data ?? null);
        setFailure(data ? null : describeFailure(error, t.unknown).message);
      })
      .catch(() => current && setFailure(t.network));
    return () => {
      current = false;
    };
  }, [api, category, kind, t.network, t.unknown]);

  async function upload(form: HTMLFormElement) {
    const body = new FormData(form);
    const file = body.get("file");
    if (!(file instanceof File) || file.size === 0) {
      setFailure(t.chooseFile);
      return;
    }
    body.set("category", category);
    body.set("ad_type", kind);
    setBusy(true);
    setFailure(null);
    try {
      // FormData goes as multipart: the browser sets the boundary.
      const { data, error } = await api.POST("/me/business/imports", { body: body as never });
      if (data) setJob(data.data);
      else setFailure(describeFailure(error, t.unknown, ["file"]).message);
    } catch {
      setFailure(t.network);
    }
    setBusy(false);
  }

  function download() {
    if (!columns) return;
    const blob = new Blob([templateCsv(columns.data, t.required)], { type: "text/csv;charset=utf-8" });
    const link = document.createElement("a");
    link.href = URL.createObjectURL(blob);
    link.download = `marketeka-${category}-${kind}.csv`;
    link.click();
    URL.revokeObjectURL(link.href);
  }

  if (job) {
    return <ImportResult job={job} locale={locale} t={t} onAgain={() => setJob(null)} onDone={setJob} />;
  }

  return (
    <div className="space-y-4">
      <Card className="space-y-4">
        <h2 className="text-lg font-semibold">{t.step1}</h2>
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <SelectField id="import-category" label={t.category} value={category} onChange={(event) => setCategory(event.target.value)}>
            <option value="">{t.chooseCategory}</option>
            {categories.map((item) => (
              <option key={item.slug} value={item.slug}>
                {item.name}
              </option>
            ))}
          </SelectField>
          {chosen && chosen.adTypes.length > 1 ? (
            <SelectField id="import-ad-type" label={t.adType} value={kind} onChange={(event) => setAdType(event.target.value as AdType)}>
              {chosen.adTypes.map((type) => (
                <option key={type} value={type}>
                  {t.adTypes[type]}
                </option>
              ))}
            </SelectField>
          ) : null}
        </div>
        {category && !columns && !failure ? <p className="text-sm text-muted">{t.loadingColumns}</p> : null}
        {columns && category ? <Columns columns={columns} t={t} onDownload={download} /> : null}
      </Card>

      {columns && category ? (
        <Card>
          <form
            className="space-y-3"
            onSubmit={(event) => {
              event.preventDefault();
              void upload(event.currentTarget);
            }}
          >
            <h2 className="text-lg font-semibold">{t.step2}</h2>
            <TextField id="import-file" name="file" type="file" label={t.file} accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" />
            <Button type="submit" disabled={busy}>
              {busy ? t.checking : t.check}
            </Button>
          </form>
        </Card>
      ) : null}

      {failure ? (
        <Banner tone="danger" role="alert">
          {failure}
        </Banner>
      ) : null}
    </div>
  );
}

/** The category's columns: the heading to use, its name, whether a row must fill it and what it holds. */
function Columns({ columns, t, onDownload }: { columns: ImportColumns; t: StockImportText; onDownload: () => void }) {
  return (
    <div className="space-y-3">
      <h3 className="font-semibold">{t.columns}</h3>
      <p className="text-sm text-muted">{t.columnsIntro}</p>
      <ul className="divide-y divide-line rounded-xl border border-line text-sm">
        {columns.data.map((column) => (
          <li key={column.key} className="space-y-1 p-3">
            <p className="flex flex-wrap items-baseline gap-x-2">
              <code className="font-mono font-semibold">{column.key}</code>
              <span>{column.label}</span>
              <span className={column.required ? "text-danger" : "text-muted"}>{column.required ? t.required : t.optional}</span>
            </p>
            <p className="text-muted">{describe(column, t)}</p>
          </li>
        ))}
      </ul>
      <p className="text-sm text-muted">{fill(t.limits, { rows: columns.meta.max_rows, size: formatFileSize(columns.meta.max_bytes) })}</p>
      <Button type="button" variant="secondary" onClick={onDownload}>
        {t.template}
      </Button>
    </div>
  );
}

/** What a cell of the column may hold, in words. */
export function describe(column: ImportColumn, t: StockImportText): string {
  const choices = column.choices.join(", ") + (column.more_choices > 0 ? ` ${fill(t.more, { count: column.more_choices })}` : "");
  const what = column.kind === "choice" || column.kind === "choices" ? fill(t.kinds[column.kind], { choices }) : t.kinds[column.kind];
  return column.units.length > 1 ? `${what}. ${fill(t.units, { units: column.units.join(", ") })}` : what;
}

/**
 * Every row of a checked file: right, or what to fix in which column; then "Make n drafts". Once
 * made, each row links to its draft's photo step.
 */
export function ImportResult({ job, locale, t, onAgain, onDone }: { job: ImportJob; locale: Locale; t: StockImportText; onAgain?: () => void; onDone?: (job: ImportJob) => void }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);
  const rows = job.rows ?? [];

  async function make() {
    setBusy(true);
    setFailure(null);
    try {
      const { data, error } = await api.POST("/me/business/imports/{id}/confirm", { params: { path: { id: job.id } } });
      if (data) {
        toast(fill(t.made, { count: data.data.created }), "success");
        onDone?.(data.data);
        router.refresh();
      } else {
        setFailure(describeFailure(error, t.unknown).message);
      }
    } catch {
      setFailure(t.network);
    }
    setBusy(false);
  }

  return (
    <div className="space-y-4">
      <Card className="space-y-3">
        <h2 className="text-lg font-semibold">{t.result}</h2>
        <p className="text-sm text-muted">{`${job.file_name} · ${job.category.path.join(" › ")} · ${t.adTypes[job.ad_type]}`}</p>
        <p className="font-semibold">{fill(t.counts, { total: job.total, ready: job.ready, failed: job.failed })}</p>
        {job.ignored_columns.length > 0 ? <p className="text-sm text-muted">{fill(t.ignored, { names: job.ignored_columns.join(", ") })}</p> : null}
        {job.status === "checked" ? (
          job.ready > 0 ? (
            <div className="space-y-2">
              {job.failed > 0 ? <p className="text-sm">{t.fixNote}</p> : null}
              <div className="flex flex-wrap gap-2">
                <Button type="button" disabled={busy} onClick={() => void make()}>
                  {busy ? t.making : fill(t.make, { count: job.ready })}
                </Button>
                {onAgain ? (
                  <Button type="button" variant="ghost" disabled={busy} onClick={onAgain}>
                    {t.step2}
                  </Button>
                ) : null}
              </div>
            </div>
          ) : (
            <div className="space-y-2">
              <Banner tone="caution">{t.nothingRight}</Banner>
              {onAgain ? (
                <Button type="button" variant="secondary" onClick={onAgain}>
                  {t.step2}
                </Button>
              ) : null}
            </div>
          )
        ) : (
          <div className="space-y-2">
            <Banner tone="success">{fill(t.made, { count: job.created })}</Banner>
            <Link href={localePath(locale, "/post")} className="inline-flex min-h-11 items-center text-primary underline">
              {t.drafts}
            </Link>
          </div>
        )}
        {failure ? (
          <Banner tone="danger" role="alert">
            {failure}
          </Banner>
        ) : null}
      </Card>

      <ol className="space-y-2" aria-label={t.result}>
        {rows.map((row) => (
          <li key={row.line} className="rounded-xl border border-line p-3 text-sm">
            <p className="flex flex-wrap items-center gap-x-2">
              <span className="text-muted">{fill(t.line, { line: row.line })}</span>
              <span className="font-semibold">{row.title}</span>
              <span className={`ms-auto inline-flex items-center gap-1 ${row.ok ? "text-success" : "text-danger"}`}>
                <Icon name={row.ok ? "check" : "alert"} className="size-4" />
                {row.ok ? t.right : t.toFix}
              </span>
            </p>
            {row.errors.length > 0 ? (
              <ul className="mt-2 list-disc space-y-1 ps-5">
                {row.errors.map((problem) => (
                  <li key={problem.column}>
                    <span className="font-semibold">{problem.label}</span>: {problem.message}
                  </li>
                ))}
              </ul>
            ) : null}
            {row.draft ? (
              <Link href={localePath(locale, `/post/${row.draft}/photos`)} className="mt-2 inline-flex min-h-11 items-center text-primary underline">
                {t.openDraft}
              </Link>
            ) : null}
          </li>
        ))}
      </ol>
    </div>
  );
}
