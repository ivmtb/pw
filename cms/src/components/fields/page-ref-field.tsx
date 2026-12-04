import { useQuery } from "@tanstack/react-query"

import { pw } from "@/lib/pw"
import { ChoiceCheckboxes, ChoiceSelect, valueId, valueIds, type Choice } from "./choice-controls"
import { FieldShell, fieldId } from "./field-shell"
import type { FieldProps } from "./types"

/**
 * Page reference field: the pages ProcessWire allows for this field and page
 * (`/api/pw/fields/{name}/options/`), as checkboxes (several) or a select (one). Values are
 * `{ id, title }` objects, like JsonApi's compact references.
 */
export function PageRefField({ field, value, onChange, editable, path, ctx }: FieldProps) {
  const { data, isPending } = useQuery({
    queryKey: ["pw", "field-options", field.name, ctx.target],
    queryFn: () => pw.fieldOptions(field.name, ctx.target),
    staleTime: 5 * 60 * 1000,
  })
  const choices: Choice[] = (data?.items ?? []).map((o) => ({ id: o.id, label: o.title || String(o.id), raw: { id: o.id, title: o.title } }))
  // Keep current values selectable even when they are not in the list (e.g. beyond the limit)
  for (const item of Array.isArray(value) ? value : value ? [value] : []) {
    const id = valueId(item)
    if (id != null && !choices.some((c) => c.id === id)) {
      const title = (item as { title?: string }).title
      choices.push({ id, label: title || `#${id}`, raw: item as Record<string, unknown> })
    }
  }
  const byId = (id: number) => choices.find((c) => c.id === id)?.raw ?? { id }
  const id = fieldId(path)

  if (field.multiple) {
    return (
      <FieldShell field={field} path={path} error={ctx.errors[path]} editable={editable} group>
        {isPending ? (
          <p className="text-sm text-muted-foreground">Loading…</p>
        ) : (
          <ChoiceCheckboxes id={id} choices={choices} selected={valueIds(value)} disabled={!editable} onChange={(ids) => onChange(ids.map(byId))} />
        )}
      </FieldShell>
    )
  }
  return (
    <FieldShell field={field} path={path} error={ctx.errors[path]} editable={editable}>
      <ChoiceSelect
        id={id}
        choices={choices}
        selected={valueId(value)}
        disabled={!editable || isPending}
        invalid={!!ctx.errors[path]}
        onChange={(v) => onChange(v == null ? null : byId(v))}
      />
    </FieldShell>
  )
}
