import { useSuspenseQuery } from "@tanstack/react-query"
import { createFileRoute } from "@tanstack/react-router"

import { PageEditor } from "@/components/page-editor"
import { PageHeader } from "@/components/page-header"
import { Empty, EmptyDescription, EmptyHeader, EmptyTitle } from "@/components/ui/empty"
import { cmsKeys, useWebsite } from "@/lib/cms"
import { pageWithSchemaQueryOptions } from "@/lib/pw"

/**
 * Website settings managed only in the ProcessWire admin (Cms module fields): which languages
 * the website uses and which templates it offers for new pages
 */
const ADMIN_ONLY_FIELDS = ["website_languages", "page_templates"]

/**
 * The website page itself: its settings (name, logo, description and any fields the project
 * added). Website admins only. Languages and page templates are set in the ProcessWire admin.
 */
export const Route = createFileRoute("/_app/$site/settings")({
  staticData: { title: "Website settings" },
  component: SettingsPage,
})

function SettingsPage() {
  const website = useWebsite()
  if (website.role !== "admin") {
    return (
      <Empty className="border">
        <EmptyHeader>
          <EmptyTitle>Only website admins can change the settings</EmptyTitle>
          <EmptyDescription>Ask an administrator if something needs to change.</EmptyDescription>
        </EmptyHeader>
      </Empty>
    )
  }
  return <SettingsForm id={website.id} />
}

function SettingsForm({ id }: { id: number }) {
  const website = useWebsite()
  const { data: page } = useSuspenseQuery(pageWithSchemaQueryOptions(id))
  return (
    <>
      <PageHeader title="Website settings" description={`Name, logo and description of ${website.title}.`} />
      <PageEditor page={page} languages={website.languages} title="Website settings" invalidates={[cmsKeys.all]} exclude={ADMIN_ONLY_FIELDS} />
    </>
  )
}
