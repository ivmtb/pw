import { useSuspenseQuery } from "@tanstack/react-query"
import { createFileRoute, notFound } from "@tanstack/react-router"

import { HeaderActions } from "@/components/header-actions"
import { PageForm } from "@/components/page-form"
import { PageHeader } from "@/components/page-header"
import { ITEM_TEMPLATE, itemKeys } from "@/features/blueprint/api"
import { ActivityDrawer } from "@/features/page-activity-log/activity-log"
import { pageWithSchemaQueryOptions } from "@/lib/pw"

/** Edit an item with the admin's form for `blueprint_item` (<PageForm page>). */
export const Route = createFileRoute("/_app/items/$id")({
  staticData: { title: "Edit item" },
  params: { parse: ({ id }) => ({ id: Number(id) }), stringify: ({ id }) => ({ id: String(id) }) },
  loader: async ({ context, params }) => {
    if (!Number.isInteger(params.id) || params.id <= 0) throw notFound()
    const page = await context.queryClient.ensureQueryData(pageWithSchemaQueryOptions(params.id))
    if (page.template !== ITEM_TEMPLATE) throw notFound()
  },
  component: EditItemPage,
})

function EditItemPage() {
  const { id } = Route.useParams()
  const { data: page } = useSuspenseQuery(pageWithSchemaQueryOptions(id))

  return (
    <>
      <HeaderActions>
        <ActivityDrawer pageId={page.id} />
      </HeaderActions>
      <PageHeader title={page.title || "Untitled"} description="Changes are saved when you select Save changes. Files upload right away." />
      <PageForm page={page} title="Item" invalidates={[itemKeys.all]} className="max-w-3xl" />
    </>
  )
}
