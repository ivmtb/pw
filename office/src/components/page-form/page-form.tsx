import { useEffect, useMemo, type ReactNode } from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQuery, useQueryClient, type QueryKey } from "@tanstack/react-query"
import { useForm, useWatch, type Resolver } from "react-hook-form"
import { IconExternalLink } from "@tabler/icons-react"
import { z } from "zod"

import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from "@/components/ui/card"
import { Field, FieldDescription, FieldGroup, FieldLabel } from "@/components/ui/field"
import { Spinner } from "@/components/ui/spinner"
import { toast } from "@/components/ui/toast"
import { ApiError } from "@/lib/api"
import { meQueryOptions } from "@/lib/auth"
import { officeQueryOptions } from "@/lib/office"
import {
  orderedFields,
  pw,
  pwKeys,
  type FieldDescriptor,
  type PageTarget,
  type PageWithSchema,
  type TemplateSchema,
} from "@/lib/pw"
import {
  buildFormSchema,
  EDITABLE_KINDS,
  FILE_KINDS,
  fromFormValue,
  isEditable,
  isEmptyFormValue,
  isVisible,
  matchesShowIf,
  SECTION_KINDS,
  toFormValue,
  withCreateAccess,
  type FormValues,
} from "./field-rules"
import { FileField } from "./file-field"
import { PageFieldControl } from "./page-field-control"

// Responses are whole pages; callers refetch, so only the id is needed here
const savedPageSchema = z.object({ id: z.number() }).loose()
export type SavedPage = z.infer<typeof savedPageSchema>

type Section = { key: string; title: string | null; description: string | null; fields: FieldDescriptor[] }

/** Split the fields at fieldset/tab markers (fieldsetClose ends a section). */
function toSections(fields: FieldDescriptor[]): Section[] {
  const sections: Section[] = [{ key: "_main", title: null, description: null, fields: [] }]
  for (const field of fields) {
    if (SECTION_KINDS.has(field.kind)) {
      sections.push({ key: field.name, title: field.label || field.name, description: field.description ?? null, fields: [] })
    } else if (field.kind === "fieldsetClose") {
      sections.push({ key: `${field.name}-after`, title: null, description: null, fields: [] })
    } else {
      sections[sections.length - 1].fields.push(field)
    }
  }
  return sections.filter((s) => s.fields.length)
}

/** columnWidth (%) → width on md+ screens, accounting for the 1rem gap */
const widthStyle = (field: FieldDescriptor) => {
  const w = Math.min(100, Math.max(10, field.columnWidth || 100))
  return { "--field-w": `calc(${w}% - 1rem * ${(100 - w) / 100})` } as React.CSSProperties
}

const emptyValues: Record<string, unknown> = {}

export type PageFormProps = {
  /** Edit an existing page: the result of `pageWithSchemaQueryOptions(id)` (`?schema=1`) */
  page?: PageWithSchema
  /** Create a page: the template's schema (`templateSchemaQueryOptions(name)`) and the parent ID */
  create?: { template: TemplateSchema; parent: number; published?: boolean }
  /** Form name; also used in the toasts ("Site settings saved") */
  title: string
  description?: ReactNode
  /** `card` (default) for a page section, `plain` inside a Dialog or Sheet */
  variant?: "card" | "plain"
  /** Primary button label. Default: "Save changes" (edit), "Add {title}" (create) */
  submitLabel?: string
  /** Called after a successful save with the saved page (e.g. to navigate after create) */
  onSaved?: (page: SavedPage) => void | Promise<void>
  /** Shows a Cancel button (create forms, dialogs) */
  onCancel?: () => void
  /** Feature queries to refresh after a save or upload (e.g. `[itemKeys.all]` for the item list) */
  invalidates?: QueryKey[]
  className?: string
}

/**
 * The ProcessWire admin's form for a template, in Office. Use it whenever a screen should
 * edit or create a page the way the admin does; write a custom form (React Hook Form + zod,
 * in the feature folder) when the screen needs its own fields, layout or logic.
 *
 * - Fields, order, labels, descriptions, notes, required, column widths and fieldsets come
 *   from the template (template context). Add a field in a migration and it appears.
 * - Visibility follows Core: fields closed or hidden in ProcessWire, or not viewable for the
 *   user, are left out; locked or non-editable fields are read-only; `showIf` is applied live.
 * - Edit: Save sends only changed fields (PATCH). Files and images upload right away.
 * - Create: Save sends the filled-in fields (POST); files can be added once the page exists.
 * - Kinds Office can't edit (repeaters, multi-language values…) link to the System panel.
 */
export function PageForm({
  page,
  create,
  title,
  description,
  variant = "card",
  submitLabel,
  onSaved,
  onCancel,
  invalidates,
  className,
}: PageFormProps) {
  if (!page === !create) throw new Error("PageForm needs either `page` (edit) or `create` (new page)")

  const queryClient = useQueryClient()
  const { data: me } = useQuery(meQueryOptions)
  const { data: office } = useQuery(officeQueryOptions)

  const isCreate = !!create
  const pageId = page?.id ?? null
  const target: PageTarget = page ? { page: page.id } : { template: create!.template.name, parent: create!.parent }
  const values = page?.fields ?? emptyValues

  // Keyed on the template, not the `create` object, so an inline `create={{…}}` doesn't reset the form
  const createTemplate = create?.template
  const descriptors = useMemo(() => {
    if (page) return orderedFields(page.schema)
    const { order, fields } = createTemplate!
    return order.flatMap((name) => (fields[name] ? [withCreateAccess(fields[name], me)] : []))
  }, [page, createTemplate, me])

  const visible = useMemo(() => descriptors.filter(isVisible), [descriptors])
  const formFields = useMemo(() => visible.filter((f) => EDITABLE_KINDS.has(f.kind) && !f.multilanguage), [visible])
  const editableNames = useMemo(() => new Set(formFields.filter(isEditable).map((f) => f.name)), [formFields])
  const schema = useMemo(
    () => buildFormSchema(formFields.filter((f) => editableNames.has(f.name))),
    [formFields, editableNames]
  )
  const defaults = useMemo(
    () => Object.fromEntries(formFields.map((f) => [f.name, toFormValue(f, values[f.name])])) as FormValues,
    [formFields, values]
  )

  const form = useForm<FormValues>({
    resolver: zodResolver(schema) as unknown as Resolver<FormValues>,
    defaultValues: defaults,
    mode: "onSubmit",
    reValidateMode: "onBlur",
  })

  // New data from Core (after save or upload): show it, keep nothing stale
  useEffect(() => form.reset(defaults), [defaults, form])

  const watched = useWatch({ control: form.control })
  const current = useMemo(() => ({ ...values, ...watched }), [values, watched])

  /** Refetch everything that shows this page */
  const refresh = async () => {
    await Promise.all([
      pageId !== null && queryClient.invalidateQueries({ queryKey: pwKeys.page(pageId) }),
      queryClient.invalidateQueries({ queryKey: officeQueryOptions.queryKey }),
      ...(invalidates ?? []).map((queryKey) => queryClient.invalidateQueries({ queryKey })),
    ])
  }

  const save = useMutation({
    mutationFn: (data: FormValues) => {
      const editable = formFields.filter((f) => editableNames.has(f.name))
      if (create) {
        const fields = Object.fromEntries(
          editable.filter((f) => !isEmptyFormValue(data[f.name])).map((f) => [f.name, fromFormValue(f, data[f.name])])
        )
        return pw.createPage(
          { template: create.template.name, parent: create.parent, published: create.published, fields },
          savedPageSchema
        )
      }
      // Changed = differs from what was loaded (formState.dirtyFields only updates when read during render)
      const changed = editable.filter((f) => JSON.stringify(data[f.name]) !== JSON.stringify(defaults[f.name]))
      if (!changed.length) return Promise.resolve({ id: page!.id })
      const fields = Object.fromEntries(changed.map((f) => [f.name, fromFormValue(f, data[f.name])]))
      return pw.updatePage(page!.id, { fields }, savedPageSchema)
    },
    onSuccess: async (saved) => {
      await refresh()
      toast.add({ title: isCreate ? `${title} added` : `${title} saved`, type: "success" })
      await onSaved?.(saved)
    },
    onError: (error) => {
      if (error instanceof ApiError && error.status === 422) {
        let shown = false
        for (const [key, message] of Object.entries(error.errors)) {
          const name = key.split(".")[0]
          if (name in defaults) {
            form.setError(name, { message }, { shouldFocus: !shown })
            shown = true
          }
        }
        if (shown) return
      }
      toast.add({
        title: isCreate ? `Couldn't add ${title.toLowerCase()}` : `Couldn't save ${title.toLowerCase()}`,
        description: error instanceof ApiError ? Object.values(error.errors)[0] ?? error.message : "Check your connection and try again.",
        type: "error",
      })
    },
  })

  const sections = toSections(visible)
  const hasFormFields = editableNames.size > 0
  const editInAdmin = office?.links.admin && pageId !== null ? `${office.links.admin}page/edit/?id=${pageId}` : null

  function renderField(field: FieldDescriptor) {
    if (!matchesShowIf(field.showIf, current)) return null
    const editable = isEditable(field)

    let content: ReactNode
    if (FILE_KINDS.has(field.kind)) {
      content = <FileField field={field} pageId={pageId} value={values[field.name]} editable={editable} onChanged={refresh} />
    } else if (EDITABLE_KINDS.has(field.kind) && !field.multilanguage) {
      content = <PageFieldControl field={field} control={form.control} target={target} editable={editable} />
    } else {
      content = (
        <Field data-disabled>
          <FieldLabel>{field.label || field.name}</FieldLabel>
          <FieldDescription>
            {editInAdmin ? (
              <>
                This field is edited in the{" "}
                <a href={editInAdmin} target="_blank" rel="noopener" className="inline-flex items-center gap-1 underline underline-offset-4">
                  System panel
                  <IconExternalLink className="size-3.5" />
                </a>
                .
              </>
            ) : isCreate ? (
              "You can fill in this field in the System panel after saving."
            ) : (
              "This field can't be edited here."
            )}
          </FieldDescription>
        </Field>
      )
    }

    return (
      <div key={field.name} className="w-full md:w-(--field-w)" style={widthStyle(field)}>
        {content}
      </div>
    )
  }

  const body = (
    <FieldGroup>
      {sections.map((section) => (
        <section key={section.key} className="flex flex-col gap-4" aria-label={section.title ?? undefined}>
          {section.title && (
            <div className="flex flex-col gap-1 border-b pb-2">
              <h2 className="text-base font-medium">{section.title}</h2>
              {section.description && <p className="text-sm text-muted-foreground">{section.description}</p>}
            </div>
          )}
          <div className="flex flex-wrap gap-x-4 gap-y-6">{section.fields.map(renderField)}</div>
        </section>
      ))}
      {!sections.length && <p className="text-sm text-muted-foreground">There are no fields you can see here.</p>}
    </FieldGroup>
  )

  const actions = (hasFormFields || onCancel) && (
    <>
      {onCancel ? (
        <Button type="button" variant="outline" disabled={save.isPending} onClick={onCancel}>
          Cancel
        </Button>
      ) : (
        !isCreate && (
          <Button
            type="button"
            variant="outline"
            disabled={!form.formState.isDirty || save.isPending}
            onClick={() => form.reset(defaults)}
          >
            Discard changes
          </Button>
        )
      )}
      {hasFormFields && (
        <Button type="submit" disabled={save.isPending}>
          {save.isPending && <Spinner data-icon="inline-start" />}
          {submitLabel ?? (isCreate ? `Add ${title.toLowerCase()}` : "Save changes")}
        </Button>
      )}
    </>
  )

  return (
    <form
      noValidate
      onSubmit={form.handleSubmit((data) => save.mutate(data))}
      aria-label={title}
      className={className}
    >
      {variant === "card" ? (
        <Card>
          <CardHeader>
            <CardTitle>{title}</CardTitle>
            {description && <CardDescription>{description}</CardDescription>}
          </CardHeader>
          <CardContent>{body}</CardContent>
          {actions && <CardFooter className="justify-end gap-2 border-t">{actions}</CardFooter>}
        </Card>
      ) : (
        <div className="flex flex-col gap-6">
          {body}
          {actions && <div className="flex justify-end gap-2">{actions}</div>}
        </div>
      )}
    </form>
  )
}
