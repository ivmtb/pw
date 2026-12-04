import { createFileRoute, notFound, Outlet } from "@tanstack/react-router"

import { websitesQueryOptions } from "@/lib/cms"

/** A collection of the current website, by name; unknown names are 404. */
export const Route = createFileRoute("/_app/$site/collections/$collection")({
  loader: async ({ context, params }) => {
    const websites = await context.queryClient.ensureQueryData(websitesQueryOptions)
    const collection = websites.find((w) => w.name === params.site)?.collections.find((c) => c.name === params.collection)
    if (!collection) throw notFound()
    return { crumb: collection.title }
  },
  component: Outlet,
})
