import { useEffect, useState } from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useQuery, useQueryClient } from "@tanstack/react-query"
import { useForm, useWatch } from "react-hook-form"

import { FormInput, FormSelect, FormSwitch, useFormMutation } from "@/components/custom-form"
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from "@/components/ui/alert-dialog"
import { Button } from "@/components/ui/button"
import { FieldGroup } from "@/components/ui/field"
import { Spinner } from "@/components/ui/spinner"
import { hasPermission, meQueryOptions } from "@/lib/auth"
import type { Website } from "@/lib/cms"
import { descendantsQueryOptions, pwKeys, templateSchemaQueryOptions } from "@/lib/pw"
import { isHomePage, pagesKeys, pageSettingsSchema, parentOptions, savePageSettings, toSettings, useTemplateLabels, type PageSettings } from "./api"

type SettingsPage = {
  id: number
  name: string
  title: string
  parentId: number
  template: string
  published: boolean
  hidden: boolean
  access: { publish: boolean; move: boolean; edit: boolean }
}

/**
 * A page's settings: name (its URL segment), parent, template and (Quick edit) title,
 * published and hidden. Used in the edit screen's sidebar and in Quick edit. Changing the template asks
 * first and names the fields whose content would be lost.
 */
export function PageSettingsForm({
  website,
  root,
  page,
  withStatus = false,
  formId,
  onSaved,
  footer,
}: {
  website: Website
  root: { id: number; path: string }
  page: SettingsPage
  /** Also show Title, Published and Hidden (Quick edit; the edit screen has them elsewhere) */
  withStatus?: boolean
  /** Lets a dialog's submit button outside the form submit it */
  formId: string
  onSaved?: () => void
  /** Rendered after the fields (e.g. a Save button) with the pending state */
  footer?: (pending: boolean, dirty: boolean) => React.ReactNode
}) {
  const queryClient = useQueryClient()
  const { data: me } = useQuery(meQueryOptions)
  const { data: pages = [] } = useQuery(descendantsQueryOptions(root.id))
  const templates = website.pageTemplates.includes(page.template) ? website.pageTemplates : [page.template, ...website.pageTemplates]
  const labels = useTemplateLabels(templates)
  const canTemplate = page.access.edit && hasPermission(me, "page-template") && templates.length > 1

  const form = useForm<PageSettings>({ resolver: zodResolver(pageSettingsSchema), defaultValues: toSettings(page) })
  useEffect(() => form.reset(toSettings(page)), [page, form])
  const template = useWatch({ control: form.control, name: "template" })

  // Fields the page would lose with another template
  const { data: current } = useQuery(templateSchemaQueryOptions(page.template))
  const { data: next } = useQuery({ ...templateSchemaQueryOptions(template), enabled: template !== page.template })
  const lost =
    current && next && template !== page.template
      ? current.order.filter((name) => !next.fields[name] && !["fieldsetOpen", "fieldsetClose", "tabOpen"].includes(current.fields[name]?.kind)).map((name) => current.fields[name]?.label || name)
      : []
  const [confirming, setConfirming] = useState<PageSettings | null>(null)

  const save = useFormMutation({
    form,
    mutationFn: (values: PageSettings) => savePageSettings(page, values),
    fieldMap: { title: "title", name: "name", parent: "parent", template: "template" },
    invalidates: [pwKeys.all, pagesKeys.all],
    successMessage: `${page.title} saved`,
    errorMessage: `Couldn't save ${page.title}`,
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: pwKeys.page(page.id) })
      onSaved?.()
    },
  })

  const submit = form.handleSubmit((values) => {
    if (values.template !== page.template && lost.length) setConfirming(values)
    else save.mutate(values)
  })

  const isHome = isHomePage(page, root)

  return (
    <>
      <form id={formId} noValidate onSubmit={submit}>
        <FieldGroup className="gap-4">
          {withStatus && <FormInput control={form.control} name="title" label="Title" required disabled={!page.access.edit} />}
          <FormInput
            control={form.control}
            name="name"
            label="Name (slug)"
            required
            disabled={!page.access.edit || isHome}
            autoCapitalize="none"
            spellCheck={false}
            description={isHome ? "The home page is always named home: it is the website's /." : "The page's part of the URL."}
          />
          <FormSelect
            control={form.control}
            name="parent"
            label="Parent"
            description={isHome ? "The home page always stays at the top level." : undefined}
            disabled={!page.access.move || isHome}
            options={parentOptions(pages, root, page)}
          />
          {canTemplate && (
            <FormSelect
              control={form.control}
              name="template"
              label="Template"
              options={templates.map((name) => ({ value: name, label: labels[name] ?? name }))}
              description={lost.length ? `Changing it removes: ${lost.join(", ")}.` : undefined}
            />
          )}
          {withStatus && (
            <>
              <FormSwitch
                control={form.control}
                name="published"
                label="Published"
                description={isHome ? "The home page is always published." : undefined}
                disabled={!page.access.publish || (isHome && page.published)}
              />
              <FormSwitch control={form.control} name="hidden" label="Hidden" description="Hidden pages stay online but out of menus and lists." disabled={!page.access.edit} />
            </>
          )}
          {footer?.(save.isPending, form.formState.isDirty)}
        </FieldGroup>
      </form>
      <AlertDialog open={!!confirming} onOpenChange={(open) => !open && setConfirming(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Change the template to {labels[confirming?.template ?? ""] ?? confirming?.template}?</AlertDialogTitle>
            <AlertDialogDescription>The content of these fields is deleted: {lost.join(", ")}.</AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancel</AlertDialogCancel>
            <AlertDialogAction
              variant="destructive"
              onClick={() => {
                if (confirming) save.mutate(confirming)
                setConfirming(null)
              }}
            >
              Change template
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  )
}

/** Save button for the settings form */
export function SettingsSaveButton({ pending, dirty, label = "Save" }: { pending: boolean; dirty: boolean; label?: string }) {
  return (
    <Button type="submit" variant="outline" disabled={pending || !dirty}>
      {pending && <Spinner data-icon="inline-start" />}
      {label}
    </Button>
  )
}
