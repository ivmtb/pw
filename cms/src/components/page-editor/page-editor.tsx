import { useMemo, useState, type ReactNode } from "react"
import { useMutation, useQuery, useQueryClient, type QueryKey } from "@tanstack/react-query"
import { useBlocker } from "@tanstack/react-router"
import { z } from "zod"

import { FieldList, emptyValue, isEditable, isEmptyValue, isVisible, ordered, toWriteValue, withCreateAccess } from "@/components/fields"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardFooter } from "@/components/ui/card"
import { Spinner } from "@/components/ui/spinner"
import { toast } from "@/components/ui/toast"
import { ApiError } from "@/lib/api"
import { meQueryOptions } from "@/lib/auth"
import {
  languagesQueryOptions,
  pw,
  pwKeys,
  type FieldSet,
  type Language,
  type PageTarget,
  type PageWithSchema,
  type TemplateSchema,
} from "@/lib/pw"

const savedPageSchema = z.object({ id: z.number() }).loose()
export type SavedPage = z.infer<typeof savedPageSchema>

type Values = Record<string, unknown>

export type PageEditorProps = {
  /** Edit: the page with values and schema (`pageWithSchemaQueryOptions(id)`) */
  page?: PageWithSchema
  /** Create: the template's schema and the parent page */
  create?: { template: TemplateSchema; parent: number }
  /** Language names the website edits (default first); multi-language fields show these */
  languages: string[]
  /** Used in toasts ("Product saved") */
  title: string
  /** `card` (default) on a page, `plain` inside a Sheet or Dialog */
  variant?: "card" | "plain"
  submitLabel?: string
  onSaved?: (page: SavedPage) => void | Promise<void>
  onCancel?: () => void
  /** Queries to refresh after a save (lists showing the page) */
  invalidates?: QueryKey[]
  /** Extra content above the fields (status switches, URL…) */
  header?: ReactNode
  /** Field names left out of the form (managed elsewhere, e.g. only in the ProcessWire admin) */
  exclude?: string[]
}

/**
 * The CMS form for any page: every field of its template, in template layout (fieldsets,
 * tabs, column widths), each with the component for its kind (components/fields), including
 * repeaters, FieldsetPages, files, images and multi-language values.
 *
 * - Edit: values are read with `?translations=1`; Save sends only changed fields (PATCH),
 *   written in JsonApi's format (`toWriteValue`). Files upload right away.
 * - Create: Save sends the filled-in fields (POST). Files can be added after saving.
 * - Core's 422 errors (`title`, `gallery.0.caption`) land on their fields.
 * - Leaving with unsaved changes asks first.
 */
export function PageEditor({
  page,
  create,
  languages,
  title,
  variant = "card",
  submitLabel,
  onSaved,
  onCancel,
  invalidates,
  header,
  exclude,
}: PageEditorProps) {
  if (!page === !create) throw new Error("PageEditor needs either `page` (edit) or `create` (new page)")

  const queryClient = useQueryClient()
  const { data: me } = useQuery(meQueryOptions)
  const { data: allLanguages = [] } = useQuery(languagesQueryOptions)

  const isCreate = !!create
  const pageId = page?.id ?? null
  const target: PageTarget = page ? { page: page.id } : { template: create!.template.name, parent: create!.parent }

  const websiteLanguages: Language[] = useMemo(() => {
    const byName = new Map(allLanguages.map((l) => [l.name, l]))
    const list = languages.flatMap((name) => (byName.has(name) ? [byName.get(name)!] : []))
    return list.length ? list : allLanguages
  }, [languages, allLanguages])

  const createTemplate = create?.template
  const excluded = (exclude ?? []).join(",")
  const set: FieldSet = useMemo(() => {
    const skip = new Set(excluded ? excluded.split(",") : [])
    const base = page
      ? page.schema
      : {
          order: createTemplate!.order,
          fields: Object.fromEntries(Object.entries(createTemplate!.fields).map(([name, f]) => [name, withCreateAccess(f, me)])),
        }
    return skip.size ? { order: base.order.filter((name) => !skip.has(name)), fields: base.fields } : base
  }, [page, createTemplate, me, excluded])

  const initial: Values = useMemo(() => {
    if (page) return page.fields
    const names = websiteLanguages.map((l) => l.name)
    return Object.fromEntries(ordered(set).filter(isVisible).map((f) => [f.name, emptyValue(f, names)]))
  }, [page, set, websiteLanguages])

  const [baseline, setBaseline] = useState<Values>(initial)
  const [values, setValues] = useState<Values>(initial)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [loaded, setLoaded] = useState(initial)

  // New data from Core (after save or refetch): show it
  if (initial !== loaded) {
    setLoaded(initial)
    setBaseline(initial)
    setValues(initial)
    setErrors({})
  }

  const editableFields = useMemo(() => ordered(set).filter((f) => isVisible(f) && isEditable(f)), [set])
  const changed = editableFields.filter((f) => JSON.stringify(values[f.name]) !== JSON.stringify(baseline[f.name]))
  const dirty = isCreate ? editableFields.some((f) => !isEmptyValue(values[f.name])) : changed.length > 0

  useBlocker({
    shouldBlockFn: () => !window.confirm("You have unsaved changes. Leave without saving?"),
    disabled: !dirty,
    enableBeforeUnload: () => dirty,
  })

  function setField(name: string, value: unknown, options?: { committed?: boolean }) {
    setValues((v) => ({ ...v, [name]: value }))
    if (options?.committed) setBaseline((b) => ({ ...b, [name]: value }))
    setErrors((e) => {
      const next = Object.fromEntries(Object.entries(e).filter(([key]) => key !== name && !key.startsWith(`${name}.`)))
      return Object.keys(next).length === Object.keys(e).length ? e : next
    })
  }

  const save = useMutation({
    mutationFn: async () => {
      if (create) {
        const fields = Object.fromEntries(
          editableFields.filter((f) => !isEmptyValue(values[f.name])).map((f) => [f.name, toWriteValue(f, values[f.name])])
        )
        return pw.createPage({ template: create.template.name, parent: create.parent, fields }, savedPageSchema)
      }
      if (!changed.length) return { id: page!.id }
      const fields = Object.fromEntries(changed.map((f) => [f.name, toWriteValue(f, values[f.name])]))
      return pw.updatePage(page!.id, { fields }, savedPageSchema)
    },
    onSuccess: async (saved) => {
      setBaseline(values) // no "unsaved changes" prompt while navigating after a create
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: pwKeys.page(saved.id) }),
        ...(invalidates ?? []).map((queryKey) => queryClient.invalidateQueries({ queryKey })),
      ])
      toast.add({ title: isCreate ? `${title} added` : `${title} saved`, type: "success" })
      await onSaved?.(saved)
    },
    onError: (error) => {
      if (error instanceof ApiError && error.status === 422 && Object.keys(error.errors).length) {
        setErrors(error.errors)
        const first = Object.keys(error.errors)[0]
        requestAnimationFrame(() => document.getElementById(`f-${first.replace(/[^\w-]+/g, "-")}`)?.focus())
        toast.add({ title: "Check the highlighted fields", description: Object.values(error.errors)[0], type: "error" })
        return
      }
      toast.add({
        title: isCreate ? `Couldn't add ${title.toLowerCase()}` : `Couldn't save ${title.toLowerCase()}`,
        description: error instanceof ApiError ? error.message : "Check your connection and try again.",
        type: "error",
      })
    },
  })

  const body = (
    <div className="flex flex-col gap-6">
      {header}
      <FieldList
        set={set}
        values={values}
        onChange={setField}
        editable={page ? page.access.edit : true}
        ctx={{ pageId, target, languages: websiteLanguages, errors }}
      />
    </div>
  )

  const canSave = editableFields.length > 0 && (page ? page.access.edit : true)
  const actions = (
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
            disabled={!dirty || save.isPending}
            onClick={() => {
              setValues(baseline)
              setErrors({})
            }}
          >
            Discard changes
          </Button>
        )
      )}
      {canSave && (
        <Button type="submit" disabled={save.isPending || (!isCreate && !dirty)}>
          {save.isPending && <Spinner data-icon="inline-start" />}
          {submitLabel ?? (isCreate ? `Add ${title.toLowerCase()}` : "Save changes")}
        </Button>
      )}
    </>
  )

  return (
    <form
      noValidate
      aria-label={title}
      onSubmit={(event) => {
        event.preventDefault()
        save.mutate()
      }}
      onKeyDown={(event) => {
        if ((event.metaKey || event.ctrlKey) && event.key === "s") {
          event.preventDefault()
          if (canSave && !save.isPending) save.mutate()
        }
      }}
    >
      {variant === "card" ? (
        <Card>
          <CardContent>{body}</CardContent>
          <CardFooter className="sticky bottom-0 z-10 justify-end gap-2 border-t bg-card">{actions}</CardFooter>
        </Card>
      ) : (
        <div className="flex flex-col gap-6">
          {body}
          <div className="flex justify-end gap-2">{actions}</div>
        </div>
      )}
    </form>
  )
}
