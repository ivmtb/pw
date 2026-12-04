import { Checkbox } from "@/components/ui/checkbox"
import { Field, FieldContent, FieldDescription, FieldError, FieldLabel } from "@/components/ui/field"
import { ToggleGroup, ToggleGroupItem } from "@/components/ui/toggle-group"
import { FieldShell, RequiredMark, fieldId } from "./field-shell"
import type { FieldProps } from "./types"

/** Checkbox field: true or false. */
export function CheckboxField({ field, value, onChange, editable, path, ctx }: FieldProps) {
  const id = fieldId(path)
  const error = ctx.errors[path]
  return (
    <Field orientation="horizontal" data-invalid={!!error || undefined} data-disabled={!editable || undefined}>
      <Checkbox
        id={id}
        checked={value === true}
        onCheckedChange={(checked) => onChange(checked === true)}
        disabled={!editable}
        aria-invalid={!!error || undefined}
      />
      <FieldContent>
        <FieldLabel htmlFor={id}>
          {field.label || field.name}
          <RequiredMark field={field} />
        </FieldLabel>
        {field.description && <FieldDescription>{field.description}</FieldDescription>}
        {field.notes && <FieldDescription>{field.notes}</FieldDescription>}
        {error && <FieldError>{error}</FieldError>}
      </FieldContent>
    </Field>
  )
}

/** Toggle field: yes, no, "other" (when the field allows it) or not set (null). */
export function ToggleField({ field, value, onChange, editable, path, ctx }: FieldProps) {
  const current = value === true ? "yes" : value === false ? "no" : value === "other" ? "other" : ""
  const labels = {
    yes: String(field.yesLabel ?? "Yes"),
    no: String(field.noLabel ?? "No"),
    other: String(field.otherLabel ?? "Other"),
  }
  const choices = (field.useOther ? ["yes", "no", "other"] : ["yes", "no"]) as (keyof typeof labels)[]
  return (
    <FieldShell field={field} path={path} error={ctx.errors[path]} editable={editable} group>
      <ToggleGroup
        variant="outline"
        value={current ? [current] : []}
        disabled={!editable}
        onValueChange={(values: string[]) => {
          const next = values[values.length - 1]
          onChange(next === "yes" ? true : next === "no" ? false : next === "other" ? "other" : null)
        }}
      >
        {choices.map((choice) => (
          <ToggleGroupItem key={choice} value={choice} aria-label={labels[choice]}>
            {labels[choice]}
          </ToggleGroupItem>
        ))}
      </ToggleGroup>
    </FieldShell>
  )
}
