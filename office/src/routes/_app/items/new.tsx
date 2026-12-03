import { useSuspenseQuery } from "@tanstack/react-query"
import { createFileRoute, useNavigate } from "@tanstack/react-router"

import { PageForm } from "@/components/page-form"
import { PageHeader } from "@/components/page-header"
import { ITEM_TEMPLATE, itemContainerQueryOptions, itemKeys } from "@/features/blueprint/api"
import { templateSchemaQueryOptions } from "@/lib/pw"

/** New item with the admin's form for `blueprint_item` (<PageForm create>). */
export const Route = createFileRoute("/_app/items/new")({
  staticData: { title: "New item" },
  loader: ({ context }) =>
    Promise.all([
      context.queryClient.ensureQueryData(templateSchemaQueryOptions(ITEM_TEMPLATE)),
      context.queryClient.ensureQueryData(itemContainerQueryOptions()),
    ]),
  component: NewItemPage,
})

function NewItemPage() {
  const navigate = useNavigate()
  const { data: template } = useSuspenseQuery(templateSchemaQueryOptions(ITEM_TEMPLATE))
  const { data: parent } = useSuspenseQuery(itemContainerQueryOptions())

  return (
    <>
      <PageHeader title="New item" description="Fill in the details. You can add files after saving." />
      <PageForm
        create={{ template, parent }}
        title="Item"
        invalidates={[itemKeys.all]}
        className="max-w-3xl"
        onCancel={() => navigate({ to: "/items" })}
        onSaved={(page) => navigate({ to: "/items/$id", params: { id: page.id } })}
      />
    </>
  )
}
