import { useState } from "react"

import { Input } from "@/components/ui/input"
import { FieldShell, fieldId } from "./field-shell"
import type { FieldProps } from "./types"

/**
 * Integer, float and decimal fields. Integer and float values are numbers, decimals strings
 * (exact, as JsonApi and the Money module use them); empty is null.
 */
export function NumberField({ field, value, onChange, editable, path, ctx }: FieldProps) {
  const [text, setText] = useState(value == null ? "" : String(value))
  const [synced, setSynced] = useState(value)
  // A new value from outside (load, discard): show it; our own edits already match
  if (value !== synced) {
    setSynced(value)
    if (Number(text) !== Number(value) || (value == null) !== (text === "")) setText(value == null ? "" : String(value))
  }

  const error = ctx.errors[path] ?? (text !== "" && Number.isNaN(Number(text)) ? "Enter a number" : undefined)

  return (
    <FieldShell field={field} path={path} error={error} editable={editable}>
      <Input
        id={fieldId(path)}
        value={text}
        inputMode={field.kind === "integer" ? "numeric" : "decimal"}
        disabled={!editable}
        className="tabular-nums"
        placeholder={field.placeholder ?? undefined}
        aria-invalid={!!error || undefined}
        onChange={(event) => {
          const next = event.target.value.replace(",", ".")
          setText(next)
          if (next === "") onChange(null)
          else if (!Number.isNaN(Number(next))) onChange(field.kind === "decimal" ? next : Number(next))
        }}
      />
      {(field.min != null || field.max != null) && (
        <p className="text-xs text-muted-foreground">
          {field.min != null && field.max != null
            ? `From ${field.min} to ${field.max}`
            : field.min != null
              ? `${field.min} or more`
              : `${field.max} or less`}
        </p>
      )}
    </FieldShell>
  )
}
