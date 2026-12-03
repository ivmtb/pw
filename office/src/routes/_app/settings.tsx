import { useSuspenseQuery } from "@tanstack/react-query"
import { createFileRoute, redirect } from "@tanstack/react-router"

import { PageForm } from "@/components/page-form"
import { PageHeader } from "@/components/page-header"
import { settingsPageQueryOptions } from "@/features/settings/api"
import { officeQueryOptions } from "@/lib/office"

/**
 * Site settings, generated from the settings page's template (the home page). Which fields
 * appear and which are editable is decided in Core: field Visibility, field access, showIf.
 */
export const Route = createFileRoute("/_app/settings")({
  staticData: { title: "Settings" },
  beforeLoad: async ({ context }) => {
    const office = await context.queryClient.ensureQueryData(officeQueryOptions)
    if (!office.settings) throw redirect({ to: "/" })
    return { settingsPageId: office.settings.pageId }
  },
  loader: ({ context }) => context.queryClient.ensureQueryData(settingsPageQueryOptions(context.settingsPageId)),
  component: SettingsPage,
})

function SettingsPage() {
  const { settingsPageId } = Route.useRouteContext()
  const { data: page } = useSuspenseQuery(settingsPageQueryOptions(settingsPageId))

  return (
    <>
      <PageHeader title="Settings" description="Site-wide details used across Office and the app." />
      <PageForm page={page} title="Site settings" className="max-w-3xl" />
    </>
  )
}
