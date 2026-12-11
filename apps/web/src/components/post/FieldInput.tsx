"use client";

import { CheckboxField, SelectField, TextField } from "@/components/ui/Field";
import { fill } from "@/i18n/fill";
import { optionsFor, type Field, type FormValues } from "@/lib/posting/form";

export type FieldText = { choose: string; chooseFirst: string; yes: string; no: string; unit: string; lat: string; lng: string };

type Props = {
  field: Field;
  fields: Field[];
  values: FormValues;
  required: boolean;
  error?: string;
  t: FieldText;
  onChange: (value: unknown) => void;
  onBlur: () => void;
};

/**
 * One field of a category's form (K-2-06), drawn from its definition: a choice, a dependent
 * choice (model of a brand), several choices, yes or no, a number (in one of several units), a
 * date, text or a map point. A required field says so in its label.
 */
export function FieldInput({ field, fields, values, required, error, t, onChange, onBlur }: Props) {
  const id = `field-${field.key}`;
  const value = values[field.key];
  const label = required ? `${field.label} *` : field.label;
  const hint = field.help ?? undefined;
  const common = { id, label, hint, error, onBlur };

  switch (field.type) {
    case "select":
    case "dependent_select": {
      const options = optionsFor(field, values);
      const parent = fields.find((candidate) => candidate.key === field.depends_on);
      const waiting = field.depends_on !== null && options.length === 0;
      return (
        <SelectField {...common} value={typeof value === "string" ? value : ""} disabled={waiting} onChange={(e) => onChange(e.target.value === "" ? null : e.target.value)}>
          <option value="">{waiting && parent ? fill(t.chooseFirst, { field: parent.label }) : t.choose}</option>
          {options.map((option) => (
            <option key={option.value} value={option.value}>
              {option.label}
            </option>
          ))}
        </SelectField>
      );
    }
    case "multiselect": {
      const chosen = Array.isArray(value) ? (value as string[]) : [];
      return (
        <fieldset className="space-y-1" aria-describedby={error ? `${id}-error` : undefined}>
          <legend className="font-semibold">{label}</legend>
          {hint ? <p className="text-sm text-muted">{hint}</p> : null}
          <div className="grid gap-x-4 sm:grid-cols-2">
            {field.options.map((option) => (
              <CheckboxField
                key={option.value}
                id={`${id}-${option.value}`}
                label={option.label}
                checked={chosen.includes(option.value)}
                onBlur={onBlur}
                onChange={(e) => onChange(e.target.checked ? [...chosen, option.value] : chosen.filter((v) => v !== option.value))}
              />
            ))}
          </div>
          {error ? (
            <p id={`${id}-error`} className="text-sm font-medium text-danger">
              {error}
            </p>
          ) : null}
        </fieldset>
      );
    }
    case "boolean":
      return (
        <SelectField
          {...common}
          value={value === true ? "yes" : value === false ? "no" : ""}
          onChange={(e) => onChange(e.target.value === "" ? null : e.target.value === "yes")}
        >
          <option value="">{t.choose}</option>
          <option value="yes">{t.yes}</option>
          <option value="no">{t.no}</option>
        </SelectField>
      );
    case "integer":
    case "decimal":
    case "year": {
      const units = field.units;
      if (units.length > 1) {
        const current = value !== null && typeof value === "object" ? (value as { value?: unknown; unit?: string }) : { value: value ?? "", unit: units[0].key };
        return (
          <div className="grid grid-cols-[1fr_auto] items-end gap-2">
            <TextField
              {...common}
              inputMode="decimal"
              value={current.value === undefined || current.value === null ? "" : String(current.value)}
              onChange={(e) => onChange({ value: e.target.value, unit: current.unit ?? units[0].key })}
            />
            <SelectField id={`${id}-unit`} label={t.unit} value={current.unit ?? units[0].key} onChange={(e) => onChange({ value: current.value, unit: e.target.value })}>
              {units.map((unit) => (
                <option key={unit.key} value={unit.key}>
                  {unit.label}
                </option>
              ))}
            </SelectField>
          </div>
        );
      }
      return (
        <TextField
          {...common}
          label={units[0] ? `${label} (${units[0].label})` : label}
          inputMode={field.type === "decimal" ? "decimal" : "numeric"}
          value={value === undefined || value === null ? "" : String(value)}
          onChange={(e) => onChange(e.target.value)}
        />
      );
    }
    case "date":
      return <TextField {...common} type="date" value={typeof value === "string" ? value : ""} onChange={(e) => onChange(e.target.value)} />;
    case "location": {
      const point = (value as { lat?: string; lng?: string } | null) ?? {};
      return (
        <fieldset className="space-y-1">
          <legend className="font-semibold">{label}</legend>
          <div className="grid grid-cols-2 gap-2">
            <TextField id={`${id}-lat`} label={t.lat} inputMode="decimal" value={point.lat ?? ""} onBlur={onBlur} onChange={(e) => onChange({ ...point, lat: e.target.value })} />
            <TextField id={`${id}-lng`} label={t.lng} inputMode="decimal" value={point.lng ?? ""} onBlur={onBlur} onChange={(e) => onChange({ ...point, lng: e.target.value })} />
          </div>
          {error ? <p className="text-sm font-medium text-danger">{error}</p> : null}
        </fieldset>
      );
    }
    default:
      return <TextField {...common} value={typeof value === "string" ? value : ""} onChange={(e) => onChange(e.target.value)} />;
  }
}
