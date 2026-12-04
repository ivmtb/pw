import { ChoiceCheckboxes, ChoiceRadios, ChoiceSelect, valueId, valueIds, type Choice } from "./choice-controls"
import { FieldShell, fieldId } from "./field-shell"
import type { FieldProps } from "./types"

/**
 * Options field (FieldtypeOptions): checkboxes when several are allowed, radios when the
 * field uses radio buttons, otherwise a select. Values stay `{ id, value, title }` objects.
 */
export function OptionsField({ field, value, onChange, editable, path, ctx }: FieldProps) {
  const choices: Choice[] = (field.options ?? []).map((o) => ({ id: o.id, label: o.title || o.value || String(o.id), raw: o }))
  const byId = (id: number) => choices.find((c) => c.id === id)?.raw ?? { id }
  const id = fieldId(path)
  const inputfield = String(field.inputfield ?? "")

  if (field.multiple) {
    return (
      <FieldShell field={field} path={path} error={ctx.errors[path]} editable={editable} group>
        <ChoiceCheckboxes id={id} choices={choices} selected={valueIds(value)} disabled={!editable} onChange={(ids) => onChange(ids.map(byId))} />
      </FieldShell>
    )
  }
  if (inputfield.includes("Radios")) {
    return (
      <FieldShell field={field} path={path} error={ctx.errors[path]} editable={editable} group>
        <ChoiceRadios id={id} choices={choices} selected={valueId(value)} disabled={!editable} onChange={(v) => onChange(v == null ? null : byId(v))} />
      </FieldShell>
    )
  }
  return (
    <FieldShell field={field} path={path} error={ctx.errors[path]} editable={editable}>
      <ChoiceSelect
        id={id}
        choices={choices}
        selected={valueId(value)}
        disabled={!editable}
        invalid={!!ctx.errors[path]}
        onChange={(v) => onChange(v == null ? null : byId(v))}
      />
    </FieldShell>
  )
}
