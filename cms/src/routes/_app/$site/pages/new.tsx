import { useSuspenseQuery } from "@tanstack/react-query"
import { createFileRoute, useNavigate } from "@tanstack/react-router"

import { PageEditor } from "@/components/page-editor"
import { PageHeader } from "@/components/page-header"
import { Card, CardContent } from "@/components/ui/card"
import { Empty, EmptyDescription, EmptyHeader, EmptyTitle } from "@/components/ui/empty"
import { Field, FieldDescription, FieldLabel } from "@/components/ui/field"
import { Select, SelectContent, SelectGroup, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select"
import { newPageSearchSchema, useTemplateLabels } from "@/features/pages/api"
import { useWebsite } from "@/lib/cms"
import { templateSchemaQueryOptions } from "@/lib/pw"

/**
 * New page: the template (from ?template=, else the website's first page template) can be
 * changed in the card above the form; the form shows that template's fields.
 */
export const Route = createFileRoute("/_app/$site/pages/new")({
  staticData: { title: "New page" },
  validateSearch: newPageSearchSchema,
  component: NewPage,
})

function NewPage() {
  const website = useWebsite()
  const search = Route.useSearch()
  const navigate = Route.useNavigate()
  const parent = search.parent ?? website.pagesId ?? 0
  const labels = useTemplateLabels(website.pageTemplates)
  const template = search.template && website.pageTemplates.includes(search.template) ? search.template : website.pageTemplates[0]

  if (!template) {
    return (
      <Empty className="border">
        <EmptyHeader>
          <EmptyTitle>No page templates</EmptyTitle>
          <EmptyDescription>
            Create a <code>website_*</code> template in the System panel, then choose it in the website settings.
          </EmptyDescription>
        </EmptyHeader>
      </Empty>
    )
  }

  const items = website.pageTemplates.map((name) => ({ value: name, label: labels[name] ?? name }))

  return (
    <>
      <PageHeader title="New page" />
      {website.pageTemplates.length > 1 && (
        <Card size="sm">
          <CardContent>
            <Field orientation="horizontal" className="flex-wrap">
              <FieldLabel htmlFor="new-page-template">Template</FieldLabel>
              <Select
                items={items}
                value={template}
                onValueChange={(value) => value && navigate({ search: (prev) => ({ ...prev, template: value }), replace: true })}
              >
                <SelectTrigger id="new-page-template" className="w-64">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    {items.map((item) => (
                      <SelectItem key={item.value} value={item.value}>
                        {item.label}
                      </SelectItem>
                    ))}
                  </SelectGroup>
                </SelectContent>
              </Select>
              <FieldDescription>Decides which fields the page has. It can't be changed after saving.</FieldDescription>
            </Field>
          </CardContent>
        </Card>
      )}
      <NewPageForm key={template} template={template} parent={parent} />
    </>
  )
}

function NewPageForm({ template, parent }: { template: string; parent: number }) {
  const website = useWebsite()
  const navigate = useNavigate()
  const { data } = useSuspenseQuery(templateSchemaQueryOptions(template))
  return (
    <PageEditor
      create={{ template: data, parent }}
      languages={website.languages}
      title="Page"
      onCancel={() => navigate({ to: "/$site/pages", params: { site: website.name } })}
      onSaved={(saved) => navigate({ to: "/$site/pages/$id", params: { site: website.name, id: saved.id } })}
    />
  )
}
