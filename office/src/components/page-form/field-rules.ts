import { z } from "zod"

import type { Me } from "@/lib/auth"
import type { FieldDescriptor } from "@/lib/pw"

/**
 * Rules that turn a page's field schema (`GET /api/pw/pages/{id}/?schema=1`) into an Office
 * form. Core decides; Office follows the flags JsonApi puts on each field descriptor, so
 * editors configure forms in ProcessWire (the field's Visibility setting, field access,
 * showIf) and Office needs no code changes:
 *
 * - Hidden: `visibility` is `closed` or `hidden` (any closed or hidden Visibility option),
 *   `viewable` is false (field access), or `showIf` doesn't match the current values.
 * - Read-only: `editable` is false (no page/field edit access, `locked`, or a read-only kind).
 */

/** Kinds Office can edit with a plain control */
export const EDITABLE_KINDS = new Set([
  "text",
  "textarea",
  "richtext",
  "email",
  "url",
  "selector",
  "integer",
  "float",
  "decimal",
  "checkbox",
  "datetime",
  "options",
  "page",
])

/** File kinds: edited with uploads, not through the form submit */
export const FILE_KINDS = new Set(["file", "image"])

/** Layout markers (no value) */
export const SECTION_KINDS = new Set(["fieldsetOpen", "tabOpen"])
const SKIP_KINDS = new Set(["fieldsetClose", "password"])

/** Whether the field appears in Office at all (before showIf). */
export function isVisible(field: FieldDescriptor) {
  if (SKIP_KINDS.has(field.kind)) return false
  if (field.visibility === "closed" || field.visibility === "hidden") return false
  if (SECTION_KINDS.has(field.kind)) return true
  return field.viewable !== false
}

/** Whether the user may change the field in Office (Core's `editable` + kinds Office supports). */
export function isEditable(field: FieldDescriptor) {
  if (field.editable !== true || field.multilanguage) return false
  return EDITABLE_KINDS.has(field.kind) || FILE_KINDS.has(field.kind)
}

/**
 * Create forms have no page yet, so `GET /templates/{name}/` has no `viewable`/`editable`.
 * Fill them like Core would: field access from `/api/auth/me/`, not locked, not read-only.
 * (Core checks again on POST.)
 */
export function withCreateAccess(field: FieldDescriptor, me: Me | undefined): FieldDescriptor {
  const access = me?.access?.isSuperuser ? undefined : me?.access?.fields[field.name]
  const viewable = access?.view !== false
  return {
    ...field,
    viewable,
    editable: viewable && access?.edit !== false && !field.locked && !field.readonly,
  }
}

/** Empty or untouched values are left out of a create request */
export function isEmptyFormValue(value: FormValue) {
  return value === "" || value === false || (Array.isArray(value) && value.length === 0)
}

// ─── Form values ────────────────────────────────────────────────────────────
// Controls work with strings (inputs), booleans (checkbox) and string arrays (multi-select).
// These convert between JsonApi values and form values.

export type FormValue = string | boolean | string[]
export type FormValues = Record<string, FormValue>

const refId = (v: unknown) =>
  v && typeof v === "object" && "id" in v ? String((v as { id: unknown }).id) : v == null ? "" : String(v)

/** ISO 8601 → value for <input type="datetime-local"> (local time) */
function toLocalInput(iso: string) {
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return ""
  const pad = (n: number) => String(n).padStart(2, "0")
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`
}

export function toFormValue(field: FieldDescriptor, value: unknown): FormValue {
  switch (field.kind) {
    case "checkbox":
      return value === true || value === 1
    case "datetime":
      return typeof value === "string" ? toLocalInput(value) : ""
    case "options":
    case "page":
      if (field.multiple) return Array.isArray(value) ? value.map(refId) : []
      return refId(value)
    default:
      return value == null ? "" : String(value)
  }
}

export function fromFormValue(field: FieldDescriptor, value: FormValue): unknown {
  switch (field.kind) {
    case "checkbox":
      return value === true
    case "integer":
    case "float":
      return value === "" ? null : Number(value)
    case "decimal":
      return value === "" ? null : String(value)
    case "datetime":
      return value === "" ? null : new Date(String(value)).toISOString()
    case "options":
    case "page":
      if (field.multiple) return (value as string[]).map(Number)
      return value === "" ? null : Number(value)
    default:
      return value
  }
}

/** zod schema for the editable, visible fields. Core validates again and answers 422. */
export function buildFormSchema(fields: FieldDescriptor[]) {
  const shape: Record<string, z.ZodType> = {}
  for (const field of fields) {
    const label = field.label || field.name
    const required = !!field.required
    switch (field.kind) {
      case "checkbox":
        shape[field.name] = z.boolean()
        break
      case "options":
      case "page":
        shape[field.name] = field.multiple
          ? z.array(z.string()).refine((v) => !required || v.length > 0, `Choose at least one ${label.toLowerCase()}`)
          : z.string().refine((v) => !required || v !== "", `Choose ${label.toLowerCase()}`)
        break
      case "integer":
      case "float":
      case "decimal": {
        let s = z.string().refine((v) => v === "" || !Number.isNaN(Number(v)), "Enter a number")
        if (field.kind === "integer") s = s.refine((v) => v === "" || Number.isInteger(Number(v)), "Enter a whole number")
        if (field.min != null) s = s.refine((v) => v === "" || Number(v) >= field.min!, `Use ${field.min} or more`)
        if (field.max != null) s = s.refine((v) => v === "" || Number(v) <= field.max!, `Use ${field.max} or less`)
        shape[field.name] = s.refine((v) => !required || v !== "", `Enter ${label.toLowerCase()}`)
        break
      }
      default: {
        let s = z.string()
        if (field.maxlength) s = s.max(field.maxlength, `Use at most ${field.maxlength} characters`)
        if (field.kind === "email") s = s.refine((v) => v === "" || z.email().safeParse(v).success, "Enter a valid email address")
        if (field.kind === "url") s = s.refine((v) => v === "" || z.url().safeParse(v).success, "Enter a full address, starting with https://")
        shape[field.name] = s.refine((v) => !required || v.trim() !== "", `Enter ${label.toLowerCase()}`)
      }
    }
  }
  return z.object(shape)
}

// ─── showIf ─────────────────────────────────────────────────────────────────

/**
 * Evaluates ProcessWire `showIf` dependencies against the current form values:
 * `field=value`, `!=`, `>`, `<`, `>=`, `<=`, `%=` (contains), `a|b` alternatives, and
 * comma-separated conditions (all must match). Unknown syntax shows the field.
 */
export function matchesShowIf(showIf: string | null | undefined, values: Record<string, unknown>) {
  if (!showIf) return true
  return showIf.split(",").every((condition) => {
    const m = condition.trim().match(/^([\w|.]+)\s*(!=|>=|<=|%=|\*=|=|>|<)\s*(.*)$/)
    if (!m) return true
    const [, names, op, raw] = m
    const expected = raw.split("|").map((v) => v.trim().replace(/^["']|["']$/g, ""))
    return names.split("|").some((name) => {
      const actual = normalize(values[name.split(".")[0]])
      return actual.some((a) => compare(a, op, expected)) || (actual.length === 0 && compare("", op, expected))
    })
  })
}

function normalize(value: unknown): string[] {
  if (value === true) return ["1"]
  if (value === false || value == null) return []
  if (Array.isArray(value)) return value.map(String)
  return String(value) === "" ? [] : [String(value)]
}

function compare(actual: string, op: string, expected: string[]) {
  const num = (v: string) => (v === "" ? 0 : Number(v))
  switch (op) {
    case "=":
      return expected.some((e) => e === actual || (e === "" && actual === ""))
    case "!=":
      return expected.every((e) => e !== actual)
    case "%=":
    case "*=":
      return expected.some((e) => actual.toLowerCase().includes(e.toLowerCase()))
    case ">":
      return expected.some((e) => num(actual) > num(e))
    case "<":
      return expected.some((e) => num(actual) < num(e))
    case ">=":
      return expected.some((e) => num(actual) >= num(e))
    case "<=":
      return expected.some((e) => num(actual) <= num(e))
    default:
      return true
  }
}
