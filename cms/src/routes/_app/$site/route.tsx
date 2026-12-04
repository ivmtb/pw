import { createFileRoute, notFound, Outlet } from "@tanstack/react-router"

import { Empty, EmptyDescription, EmptyHeader, EmptyTitle } from "@/components/ui/empty"
import { lastWebsite, websitesQueryOptions } from "@/lib/cms"

/** One website: everything under /$site/ works on it. Unknown or not allowed names are 404. */
export const Route = createFileRoute("/_app/$site")({
  loader: async ({ context, params }) => {
    const websites = await context.queryClient.ensureQueryData(websitesQueryOptions)
    const website = websites.find((w) => w.name === params.site)
    if (!website) throw notFound()
    lastWebsite.set(website.name)
    return { crumb: website.title }
  },
  component: Outlet,
  notFoundComponent: () => (
    <Empty className="border">
      <EmptyHeader>
        <EmptyTitle>Website not found</EmptyTitle>
        <EmptyDescription>It doesn't exist or you can't edit it. Choose a website in the menu.</EmptyDescription>
      </EmptyHeader>
    </Empty>
  ),
})
