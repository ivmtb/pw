import { useQuery } from "@tanstack/react-query"
import { createFileRoute, notFound } from "@tanstack/react-router"
import { z } from "zod"

import { PageHeader } from "@/components/page-header"
import { MenuTree } from "@/features/menus/menu-tree"
import { useWebsite, websitesQueryOptions } from "@/lib/cms"
import { pw } from "@/lib/pw"

export const Route = createFileRoute("/_app/$site/menus/$menu")({
  loader: async ({ context, params }) => {
    const websites = await context.queryClient.ensureQueryData(websitesQueryOptions)
    const menu = websites.find((w) => w.name === params.site)?.menus.find((m) => m.name === params.menu)
    if (!menu) throw notFound()
    return { crumb: menu.title }
  },
  component: MenuPage,
})

const menuPageSchema = z.object({ id: z.number(), access: z.object({ addChildren: z.boolean() }).loose() }).loose()

function MenuPage() {
  const website = useWebsite()
  const { menu: name } = Route.useParams()
  const menu = website.menus.find((m) => m.name === name)!
  const { data: page } = useQuery({ queryKey: ["pw", "page", menu.id, "access"], queryFn: () => pw.getPage(menu.id, menuPageSchema) })

  return (
    <>
      <PageHeader title={menu.title} description={`Front ends read it from /api/cms/websites/${website.name}/menus/${menu.name}/`} />
      <MenuTree key={menu.id} menu={menu} languages={website.languages} canAdd={!!page?.access.addChildren} />
    </>
  )
}
