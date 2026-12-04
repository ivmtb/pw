import { createFileRoute, redirect } from "@tanstack/react-router"

import { Empty, EmptyDescription, EmptyHeader, EmptyTitle } from "@/components/ui/empty"
import { lastWebsite, websitesQueryOptions } from "@/lib/cms"

/** Opens the last website the user worked on, else the first one. */
export const Route = createFileRoute("/_app/")({
  beforeLoad: async ({ context }) => {
    const websites = await context.queryClient.ensureQueryData(websitesQueryOptions)
    const last = lastWebsite.get()
    const website = websites.find((w) => w.name === last) ?? websites[0]
    if (website) throw redirect({ to: "/$site/pages", params: { site: website.name } })
  },
  component: NoWebsites,
})

function NoWebsites() {
  return (
    <Empty className="border">
      <EmptyHeader>
        <EmptyTitle>No websites to edit</EmptyTitle>
        <EmptyDescription>
          Ask an administrator to give you access to a website (your user's Websites field and the website-admin or
          website-editor role).
        </EmptyDescription>
      </EmptyHeader>
    </Empty>
  )
}
