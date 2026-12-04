import { Link, useMatchRoute } from "@tanstack/react-router"
import { IconDatabase, IconFileText, IconMenu2 } from "@tabler/icons-react"
import type { ReactNode } from "react"

import { NavUser } from "@/components/nav-user"
import {
  Sidebar,
  SidebarContent,
  SidebarFooter,
  SidebarGroup,
  SidebarGroupContent,
  SidebarGroupLabel,
  SidebarHeader,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  SidebarRail,
} from "@/components/ui/sidebar"
import { WebsiteSwitcher } from "@/components/website-switcher"
import { useCurrentWebsite } from "@/lib/cms"

/**
 * The current website's parts, as Core lists them (GET /api/cms/me/websites/): its pages,
 * each collection and each menu (Website settings is in the user menu). Nothing here is configured in
 * the app: a collection or menu added in Core appears on the next load.
 */
export function AppSidebar() {
  const website = useCurrentWebsite()
  const matchRoute = useMatchRoute()

  const item = (key: string, title: string, icon: ReactNode, link: ReactNode, active: boolean) => (
    <SidebarMenuItem key={key}>
      <SidebarMenuButton isActive={active} tooltip={title} render={link as React.ReactElement}>
        {icon}
        <span>{title}</span>
      </SidebarMenuButton>
    </SidebarMenuItem>
  )

  return (
    <Sidebar collapsible="icon">
      <SidebarHeader>
        <WebsiteSwitcher />
      </SidebarHeader>
      <SidebarContent>
        {website && (
          <>
            <SidebarGroup>
              <SidebarGroupLabel>Content</SidebarGroupLabel>
              <SidebarGroupContent>
                <SidebarMenu>
                  {website.pagesId !== null &&
                    item(
                      "pages",
                      "Pages",
                      <IconFileText />,
                      <Link to="/$site/pages" params={{ site: website.name }} />,
                      !!matchRoute({ to: "/$site/pages", params: { site: website.name }, fuzzy: true })
                    )}
                </SidebarMenu>
              </SidebarGroupContent>
            </SidebarGroup>
            {website.collections.length > 0 && (
              <SidebarGroup>
                <SidebarGroupLabel>Collections</SidebarGroupLabel>
                <SidebarGroupContent>
                  <SidebarMenu>
                    {website.collections.map((collection) =>
                      item(
                        `c-${collection.id}`,
                        collection.title,
                        <IconDatabase />,
                        <Link to="/$site/collections/$collection" params={{ site: website.name, collection: collection.name }} />,
                        !!matchRoute({
                          to: "/$site/collections/$collection",
                          params: { site: website.name, collection: collection.name },
                          fuzzy: true,
                        })
                      )
                    )}
                  </SidebarMenu>
                </SidebarGroupContent>
              </SidebarGroup>
            )}
            {website.menus.length > 0 && (
              <SidebarGroup>
                <SidebarGroupLabel>Menus</SidebarGroupLabel>
                <SidebarGroupContent>
                  <SidebarMenu>
                    {website.menus.map((menu) =>
                      item(
                        `m-${menu.id}`,
                        menu.title,
                        <IconMenu2 />,
                        <Link to="/$site/menus/$menu" params={{ site: website.name, menu: menu.name }} />,
                        !!matchRoute({ to: "/$site/menus/$menu", params: { site: website.name, menu: menu.name } })
                      )
                    )}
                  </SidebarMenu>
                </SidebarGroupContent>
              </SidebarGroup>
            )}
          </>
        )}
      </SidebarContent>
      <SidebarFooter>
        <NavUser />
      </SidebarFooter>
      <SidebarRail />
    </Sidebar>
  )
}
