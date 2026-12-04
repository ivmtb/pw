import { useSuspenseQuery } from "@tanstack/react-query"
import { createFileRoute, useNavigate } from "@tanstack/react-router"

import { PageEditor } from "@/components/page-editor"
import { PageHeader } from "@/components/page-header"
import { collectionKeys } from "@/features/collections/api"
import { useWebsite, websitesQueryOptions } from "@/lib/cms"
import { templateSchemaQueryOptions } from "@/lib/pw"

export const Route = createFileRoute("/_app/$site/collections/$collection/new")({
  staticData: { title: "New" },
  loader: async ({ context, params }) => {
    const websites = await context.queryClient.ensureQueryData(websitesQueryOptions)
    const template = websites.find((w) => w.name === params.site)?.collections.find((c) => c.name === params.collection)?.itemTemplate
    if (template) await context.queryClient.ensureQueryData(templateSchemaQueryOptions(template))
  },
  component: NewItem,
})

function NewItem() {
  const { collection: name } = Route.useParams()
  const website = useWebsite()
  const navigate = useNavigate()
  const collection = website.collections.find((c) => c.name === name)!
  const { data: template } = useSuspenseQuery(templateSchemaQueryOptions(collection.itemTemplate ?? ""))
  const noun = template.label || "Item"
  const params = { site: website.name, collection: collection.name }

  return (
    <>
      <PageHeader title={`New ${noun.toLowerCase()}`} description={collection.title} />
      <PageEditor
        create={{ template, parent: collection.id }}
        languages={website.languages}
        title={noun}
        invalidates={[collectionKeys.all]}
        onCancel={() => navigate({ to: "/$site/collections/$collection", params })}
        onSaved={(saved) => navigate({ to: "/$site/collections/$collection/$id", params: { ...params, id: saved.id } })}
      />
    </>
  )
}
