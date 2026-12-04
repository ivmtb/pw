import { useSuspenseQuery } from "@tanstack/react-query"
import { createFileRoute, useNavigate } from "@tanstack/react-router"
import { useState } from "react"
import { z } from "zod"

import { DeletePageDialog } from "@/components/delete-page-dialog"
import { PageEditor } from "@/components/page-editor"
import { PageHeader } from "@/components/page-header"
import { IconHome } from "@tabler/icons-react"
import { EditLayout, PageSidebar } from "@/components/page-sidebar"
import { isHomePage, pagesRootQueryOptions, useTemplateLabels, websiteUrl } from "@/features/pages/api"
import { PageSettingsForm, SettingsSaveButton } from "@/features/pages/page-settings-form"
import { useWebsite } from "@/lib/cms"
import { pageWithSchemaQueryOptions } from "@/lib/pw"

export const Route = createFileRoute("/_app/$site/pages/$id")({
  params: { parse: (p) => ({ ...p, id: z.coerce.number().int().positive().parse(p.id) }), stringify: (p) => ({ ...p, id: String(p.id) }) },
  loader: async ({ context, params }) => {
    const page = await context.queryClient.ensureQueryData(pageWithSchemaQueryOptions(params.id))
    return { crumb: page.title }
  },
  component: EditPage,
})

function EditPage() {
  const { id } = Route.useParams()
  const website = useWebsite()
  const navigate = useNavigate()
  const { data: page } = useSuspenseQuery(pageWithSchemaQueryOptions(id))
  const { data: root } = useSuspenseQuery(pagesRootQueryOptions(website.pagesId ?? 0))
  const labels = useTemplateLabels([page.template])
  const [deleting, setDeleting] = useState(false)
  const url = websiteUrl(page, root)

  return (
    <>
      <PageHeader
        title={page.title}
        description={
          <span className="flex items-center gap-1.5">
            {isHomePage(page, root) && <IconHome className="size-4" aria-label="Home page" />}
            <span className="font-mono text-xs">{url}</span>
          </span>
        }
      />
      <EditLayout
        sidebar={
          <PageSidebar
            page={page}
            url={url}
            templateLabel={labels[page.template]}
            onDelete={() => setDeleting(true)}
            lockPublished={isHomePage(page, root) ? "The home page is always published." : undefined}
            canDelete={!isHomePage(page, root)}
            settings={
              <PageSettingsForm
                website={website}
                root={root}
                page={page}
                formId="page-settings"
                footer={(pending, dirty) => <SettingsSaveButton pending={pending} dirty={dirty} label="Save settings" />}
              />
            }
          />
        }
      >
        <PageEditor key={page.id} page={page} languages={website.languages} title="Page" />
      </EditLayout>
      <DeletePageDialog
        page={deleting ? page : null}
        noun="page"
        onOpenChange={setDeleting}
        onDeleted={() => navigate({ to: "/$site/pages", params: { site: website.name } })}
      />
    </>
  )
}
