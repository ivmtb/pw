import type { ReactNode } from "react"

import { Field, FieldDescription, FieldError, FieldLabel, FieldLegend, FieldSet } from "@/components/ui/field"
import type { FieldDescriptor } from "@/lib/pw"

/** DOM id for a value path ("gallery.0.caption" → "f-gallery-0-caption") */
export const fieldId = (path: string) => `f-${path.replace(/[^\w-]+/g, "-")}`

export function RequiredMark({ field }: { field: FieldDescriptor }) {
  return field.required ? (
    <span aria-hidden="true" className="text-destructive">
      *
    </span>
  ) : null
}

/**
 * Label, description, notes and Core's error around one field's control. `group` renders a
 * fieldset with a legend (checkbox lists, radios, repeaters), otherwise a label for `id`.
 */
export function FieldShell({
  field,
  path,
  error,
  editable,
  group,
  children,
  hideLabel,
}: {
  field: FieldDescriptor
  path: string
  error?: string
  editable: boolean
  group?: boolean
  hideLabel?: boolean
  children: ReactNode
}) {
  const label = field.label || field.name
  const help = (
    <>
      {field.notes && <FieldDescription>{field.notes}</FieldDescription>}
      {error && <FieldError>{error}</FieldError>}
    </>
  )

  if (group) {
    return (
      <FieldSet data-invalid={!!error || undefined} data-disabled={!editable || undefined} className="gap-3">
        <FieldLegend variant="label" className="mb-0">
          {label}
          <RequiredMark field={field} />
        </FieldLegend>
        {field.description && <FieldDescription className="-mt-2">{field.description}</FieldDescription>}
        {children}
        {help}
      </FieldSet>
    )
  }

  return (
    <Field data-invalid={!!error || undefined} data-disabled={!editable || undefined}>
      {!hideLabel && (
        <FieldLabel htmlFor={fieldId(path)}>
          {label}
          <RequiredMark field={field} />
        </FieldLabel>
      )}
      {field.description && <FieldDescription>{field.description}</FieldDescription>}
      {children}
      {help}
    </Field>
  )
}
