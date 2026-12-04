import { useSuspenseQuery } from "@tanstack/react-query"
import { createFileRoute } from "@tanstack/react-router"

import { PageHeader } from "@/components/page-header"
import { Empty, EmptyDescription, EmptyHeader, EmptyTitle } from "@/components/ui/empty"
import { pagesRootQueryOptions, useTemplateLabels } from "@/features/pages/api"
import { NewPageButton } from "@/features/pages/new-page-button"
import { PageTree } from "@/features/pages/page-tree"
import { useWebsite, websitesQueryOptions } from "@/lib/cms"

export const Route = createFileRoute("/_app/$site/pages/")({
  staticData: { title: "Pages" },
  loader: async ({ context, params }) => {
    const websites = await context.queryClient.ensureQueryData(websitesQueryOptions)
    const website = websites.find((w) => w.name === params.site)
    if (website?.pagesId) await context.queryClient.ensureQueryData(pagesRootQueryOptions(website.pagesId))
  },
  component: PagesPage,
})

function PagesPage() {
  const website = useWebsite()
  if (website.pagesId === null) {
    return (
      <Empty className="border">
        <EmptyHeader>
          <EmptyTitle>This website has no pages yet</EmptyTitle>
          <EmptyDescription>Add a "Website pages" page under the website in the System panel.</EmptyDescription>
        </EmptyHeader>
      </Empty>
    )
  }
  return <PagesTree pagesId={website.pagesId} />
}

function PagesTree({ pagesId }: { pagesId: number }) {
  const website = useWebsite()
  const { data: root } = useSuspenseQuery(pagesRootQueryOptions(pagesId))
  const labels = useTemplateLabels(website.pageTemplates)

  return (
    <>
      <PageHeader
        title="Pages"
        description={`The pages of ${website.title}. Drag a page by its handle to reorder it or move it under another page.`}
        actions={
          website.pageTemplates.length > 0 && (
            <NewPageButton site={website.name} parent={pagesId} templates={website.pageTemplates} labels={labels} />
          )
        }
      />
      <PageTree website={website} root={root} labels={labels} />
    </>
  )
}
