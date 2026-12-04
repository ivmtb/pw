import { Input } from "@/components/ui/input"
import { FieldShell, fieldId } from "./field-shell"
import type { FieldProps } from "./types"

const pad = (n: number) => String(n).padStart(2, "0")

/** ISO 8601 → value for a date or datetime-local input (local time) */
function toInput(iso: unknown, withTime: boolean) {
  if (typeof iso !== "string" || !iso) return ""
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return ""
  const date = `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
  return withTime ? `${date}T${pad(d.getHours())}:${pad(d.getMinutes())}` : date
}

/**
 * Datetime field: a date input, or date and time when the field has a time format. The value
 * is an ISO 8601 string (null when empty).
 */
export function DatetimeField({ field, value, onChange, editable, path, ctx }: FieldProps) {
  const withTime = !!field.timeInputFormat
  return (
    <FieldShell field={field} path={path} error={ctx.errors[path]} editable={editable}>
      <Input
        id={fieldId(path)}
        type={withTime ? "datetime-local" : "date"}
        value={toInput(value, withTime)}
        disabled={!editable}
        className="w-fit tabular-nums"
        aria-invalid={!!ctx.errors[path] || undefined}
        onChange={(event) => {
          const v = event.target.value
          onChange(v ? new Date(withTime ? v : `${v}T00:00`).toISOString() : null)
        }}
      />
    </FieldShell>
  )
}
