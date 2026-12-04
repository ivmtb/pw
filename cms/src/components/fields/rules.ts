import type { Me } from "@/lib/auth"
import type { FieldDescriptor, FieldSet } from "@/lib/pw"

/**
 * Rules for ProcessWire fields in the CMS: which kinds exist, what is shown or editable, and
 * how a value read from JsonApi is written back. Core decides through the descriptor flags
 * (visibility, viewable, editable, showIf); the CMS follows them.
 */

/** Layout markers: open a fieldset or tab; `{name}_END` (fieldsetClose) closes it */
export const LAYOUT_KINDS = new Set(["fieldsetOpen", "tabOpen", "fieldsetClose"])

/** Kinds that are shown but never written */
export const READONLY_KINDS = new Set(["pageTable", "comments"])

/** File kinds: uploads and removals go to the files endpoint right away */
export const FILE_KINDS = new Set(["file", "image"])

const NEVER_SHOWN = new Set(["password"])

/** Whether the field appears at all (before showIf). */
export function isVisible(field: FieldDescriptor) {
  if (NEVER_SHOWN.has(field.kind)) return false
  if (field.visibility === "closed" || field.visibility === "hidden") return false
  if (LAYOUT_KINDS.has(field.kind)) return true
  return field.viewable !== false
}

/** Whether the user may change the value. Sub-fields of repeaters inherit their parent's answer. */
export function isEditable(field: FieldDescriptor, parentEditable = true) {
  if (!parentEditable || READONLY_KINDS.has(field.kind) || LAYOUT_KINDS.has(field.kind)) return false
  if (field.locked || field.readonly) return false
  return field.editable !== false
}

/**
 * Create forms have no page yet, so `GET /templates/{name}/` has no `viewable`/`editable`.
 * Fill them like Core would: field access from `/api/auth/me/` (Core checks again on POST).
 */
export function withCreateAccess(field: FieldDescriptor, me: Me | undefined): FieldDescriptor {
  const access = me?.access?.isSuperuser ? undefined : me?.access?.fields[field.name]
  const viewable = access?.view !== false
  return { ...field, viewable, editable: viewable && access?.edit !== false && !field.locked && !field.readonly }
}

/** Descriptors of a field set, in order (markers included) */
export const ordered = (set: FieldSet): FieldDescriptor[] =>
  set.order.flatMap((name) => (set.fields[name] ? [set.fields[name]] : []))

/** The sub-fields of a repeater or FieldsetPage descriptor */
export const subFields = (field: FieldDescriptor): FieldSet => ({ order: field.order ?? [], fields: field.fields ?? {} })

// ─── Values ─────────────────────────────────────────────────────────────────

type Obj = Record<string, unknown>
const isObj = (v: unknown): v is Obj => !!v && typeof v === "object" && !Array.isArray(v)
const asList = (v: unknown): unknown[] => (Array.isArray(v) ? v : v == null ? [] : [v])
const refId = (v: unknown) => (isObj(v) && "id" in v ? v.id : v)

/** Value of a field on a new page or repeater item */
export function emptyValue(field: FieldDescriptor, languages: string[]): unknown {
  switch (field.kind) {
    case "checkbox":
      return false
    case "repeater":
    case "pageTable":
    case "comments":
      return []
    case "fieldsetPage":
      return { fields: {} }
    case "file":
    case "image":
    case "options":
    case "page":
      return field.multiple || field.kind === "file" || field.kind === "image" ? [] : null
    default:
      if (field.multilanguage && languages.length) return Object.fromEntries(languages.map((l) => [l, ""]))
      return field.kind === "text" || field.kind === "textarea" || field.kind === "richtext" ? "" : null
  }
}

/** Whether a value is empty (left out of create requests, shown as "Empty") */
export function isEmptyValue(value: unknown): boolean {
  if (value == null || value === "" || value === false) return true
  if (Array.isArray(value)) return value.length === 0
  if (isObj(value)) {
    if ("fields" in value) return Object.values(value.fields as Obj).every(isEmptyValue)
    if ("id" in value) return false
    return Object.values(value).every((v) => v === "" || v == null)
  }
  return false
}

/**
 * A value as read (JsonApi format) → what a write needs. Reads can mostly be sent back, but
 * files are written as `{ basename, description, tags }` lists, references as ids, and
 * repeaters/FieldsetPages recursively, without read-only sub-fields.
 */
export function toWriteValue(field: FieldDescriptor, value: unknown): unknown {
  switch (field.kind) {
    case "file":
    case "image":
      return asList(value).flatMap((file) =>
        isObj(file) && typeof file.basename === "string"
          ? [{ basename: file.basename, description: file.description ?? "", ...(file.tags != null ? { tags: file.tags } : {}) }]
          : []
      )
    case "options":
    case "page":
      return field.multiple ? asList(value).map(refId) : value == null ? null : refId(value)
    case "repeater":
      return asList(value).map((item) => {
        const row = isObj(item) ? item : {}
        return {
          ...(typeof row.id === "number" ? { id: row.id } : {}),
          fields: toWriteFields(subFields(field), isObj(row.fields) ? row.fields : {}),
        }
      })
    case "fieldsetPage":
      return { fields: toWriteFields(subFields(field), isObj(value) && isObj(value.fields) ? value.fields : {}) }
    default:
      return value
  }
}

/** Writable values of a field set (read-only kinds and layout markers left out) */
export function toWriteFields(set: FieldSet, values: Obj, parentEditable = true): Obj {
  const out: Obj = {}
  for (const field of ordered(set)) {
    if (!isEditable(field, parentEditable) || !(field.name in values)) continue
    out[field.name] = toWriteValue(field, values[field.name])
  }
  return out
}

// ─── showIf ─────────────────────────────────────────────────────────────────

/**
 * Evaluates ProcessWire `showIf` dependencies against the current values: `field=value`,
 * `!=`, `>`, `<`, `>=`, `<=`, `%=` (contains), `a|b` alternatives, comma-separated conditions
 * (all must match). Option and page values compare by id, value or title. Unknown syntax
 * shows the field.
 */
export function matchesShowIf(showIf: string | null | undefined, values: Obj) {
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
  if (Array.isArray(value)) return value.flatMap(normalize)
  if (isObj(value)) return [value.id, value.value, value.title].filter((v) => v != null && v !== "").map(String)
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

/** columnWidth (%) → CSS variable for the field's width on md+ screens (1rem gap) */
export function widthStyle(field: FieldDescriptor) {
  const w = Math.min(100, Math.max(10, field.columnWidth || 100))
  return { "--field-w": `calc(${w}% - 1rem * ${(100 - w) / 100})` } as React.CSSProperties
}
