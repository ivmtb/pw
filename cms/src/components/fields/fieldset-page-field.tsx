import { FieldList } from "./field-list"
import { subFields } from "./rules"
import type { FieldProps } from "./types"

type Obj = Record<string, unknown>

/**
 * FieldsetPage (a group of fields stored on their own page, like SEO settings): its fields
 * in a titled group, saved with the form (`{ fields }`). Files upload to the FieldsetPage.
 */
export function FieldsetPageField({ field, value, onChange, editable, path, ctx }: FieldProps) {
  const current = (value && typeof value === "object" ? value : {}) as Obj
  const fields = (current.fields as Obj) ?? {}
  const id = typeof current.id === "number" ? current.id : null
  return (
    <section aria-label={field.label || field.name} className="flex flex-col gap-4 rounded-lg border p-4">
      <div className="flex flex-col gap-1">
        <h3 className="text-sm font-medium">{field.label || field.name}</h3>
        {field.description && <p className="text-sm text-muted-foreground">{field.description}</p>}
      </div>
      <FieldList
        set={subFields(field)}
        values={fields}
        onChange={(name, v, options) => onChange({ ...current, fields: { ...fields, [name]: v } }, options)}
        editable={editable}
        ctx={{ ...ctx, pageId: id }}
        pathPrefix={`${path}.`}
      />
      {field.notes && <p className="text-sm text-muted-foreground">{field.notes}</p>}
    </section>
  )
}
