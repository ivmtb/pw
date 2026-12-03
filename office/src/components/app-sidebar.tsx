import { useQuery, useSuspenseQuery } from "@tanstack/react-query"
import { Link, useMatchRoute, useRouter } from "@tanstack/react-router"
import { useEffect } from "react"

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
import { sidebar, type SidebarItem } from "@/data"
import { can, hasPermission, meQueryOptions, type Me } from "@/lib/auth"
import { icons } from "@/lib/icons"
import { officeQueryOptions } from "@/lib/office"

/** Navigation comes from src/data/sidebar.json; Core's access decides who sees each entry. */
function isVisible(item: SidebarItem, me: Me | undefined) {
  if (!item.access) return true
  return "permission" in item.access
    ? hasPermission(me, item.access.permission)
    : can(me, item.access.template, item.access.action)
}

export function AppSidebar() {
  const { data: me } = useQuery(meQueryOptions)
  const { data: office } = useSuspenseQuery(officeQueryOptions)
  const matchRoute = useMatchRoute()
  const router = useRouter()

  // sidebar.json is checked when it loads; its routes can only be checked against the router
  useEffect(() => {
    if (!import.meta.env.DEV) return
    for (const group of sidebar.groups)
      for (const item of group.items)
        if (!router.routesByPath[item.to as keyof typeof router.routesByPath])
          console.warn(`sidebar.json: "${item.title}" links to ${item.to}, which is not a route`)
  }, [router])

  return (
    <Sidebar collapsible="icon">
      <SidebarHeader>
        <SidebarMenu>
          <SidebarMenuItem>
            <SidebarMenuButton size="lg" render={<Link to="/" />}>
              {office.logo ? (
                <div className="flex aspect-square size-8 items-center justify-center overflow-hidden rounded-md bg-white p-1">
                  <img src={office.logo} alt="" className="max-h-full max-w-full object-contain" />
                </div>
              ) : (
                <div className="flex aspect-square size-8 items-center justify-center rounded-md bg-sidebar-primary text-sidebar-primary-foreground">
                  <span className="text-sm font-semibold">{office.siteName.slice(0, 1) || "O"}</span>
                </div>
              )}
              <div className="grid flex-1 text-left leading-tight">
                <span className="truncate text-sm font-semibold">{office.siteName || "Office"}</span>
                <span className="truncate text-xs text-sidebar-foreground/70">Office</span>
              </div>
            </SidebarMenuButton>
          </SidebarMenuItem>
        </SidebarMenu>
      </SidebarHeader>
      <SidebarContent>
        {sidebar.groups.map((group) => {
          const items = group.items.filter((item) => isVisible(item, me))
          if (!items.length) return null
          return (
            <SidebarGroup key={group.label}>
              <SidebarGroupLabel>{group.label}</SidebarGroupLabel>
              <SidebarGroupContent>
                <SidebarMenu>
                  {items.map((item) => {
                    const ItemIcon = icons[item.icon]
                    return (
                    <SidebarMenuItem key={item.to}>
                      <SidebarMenuButton
                        isActive={!!matchRoute({ to: item.to, fuzzy: !item.exact })}
                        tooltip={item.title}
                        render={<Link to={item.to} />}
                      >
                        <ItemIcon />
                        <span>{item.title}</span>
                      </SidebarMenuButton>
                    </SidebarMenuItem>
                    )
                  })}
                </SidebarMenu>
              </SidebarGroupContent>
            </SidebarGroup>
          )
        })}
      </SidebarContent>
      <SidebarFooter>
        <NavUser />
      </SidebarFooter>
      <SidebarRail />
    </Sidebar>
  )
}
