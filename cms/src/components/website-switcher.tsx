import { useQuery } from "@tanstack/react-query"
import { Link } from "@tanstack/react-router"
import { IconArrowUpRight, IconCheck, IconSelector, IconWorld } from "@tabler/icons-react"

import { Badge } from "@/components/ui/badge"
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu"
import { SidebarMenu, SidebarMenuButton, SidebarMenuItem } from "@/components/ui/sidebar"
import { apps } from "@/data"
import { useCurrentWebsite, websitesQueryOptions } from "@/lib/cms"
import { shellQueryOptions } from "@/lib/framework"
import { icons } from "@/lib/icons"

/**
 * Sidebar header: the current website and a menu with the other apps (System panel, Office:
 * src/data/apps.json, links from Core) and the websites the user manages
 * (GET /api/cms/me/websites/). Switching opens the other website's pages. Hidden websites
 * (superusers only) are labelled.
 */
export function WebsiteSwitcher() {
  const { data: websites = [] } = useQuery(websitesQueryOptions)
  const current = useCurrentWebsite()
  const { data: shell } = useQuery(shellQueryOptions)
  const otherApps = apps.items.flatMap((entry) => {
    const href = shell?.links[entry.app]
    return typeof href === "string" && href ? [{ ...entry, href }] : []
  })

  return (
    <SidebarMenu>
      <SidebarMenuItem>
        <DropdownMenu>
          <DropdownMenuTrigger render={<SidebarMenuButton size="lg" className="aria-expanded:bg-sidebar-accent" />}>
            <div className="flex aspect-square size-8 items-center justify-center rounded-md bg-sidebar-primary text-sidebar-primary-foreground">
              <IconWorld className="size-4" />
            </div>
            <div className="grid flex-1 text-left leading-tight">
              <span className="truncate font-medium">{current?.title ?? "Choose a website"}</span>
              <span className="truncate text-xs text-sidebar-foreground/70">CMS</span>
            </div>
            <IconSelector className="ml-auto" />
          </DropdownMenuTrigger>
          <DropdownMenuContent className="w-(--anchor-width) min-w-56" align="start" sideOffset={4}>
            {otherApps.length > 0 && (
              <>
                <DropdownMenuGroup>
                  {otherApps.map((entry) => {
                    const EntryIcon = icons[entry.icon]
                    return (
                      <DropdownMenuItem key={entry.app} className="gap-2 p-2" render={<a href={entry.href} target="_blank" rel="noopener" />}>
                        <div className="flex size-8 shrink-0 items-center justify-center rounded-md border bg-background">
                          <EntryIcon />
                        </div>
                        <div className="grid flex-1 leading-tight">
                          <span className="truncate font-medium text-foreground">{entry.label}</span>
                          {entry.description && <span className="truncate text-xs text-muted-foreground">{entry.description}</span>}
                        </div>
                        <IconArrowUpRight className="ml-auto text-muted-foreground" aria-label="Opens in a new tab" />
                      </DropdownMenuItem>
                    )
                  })}
                </DropdownMenuGroup>
                <DropdownMenuSeparator />
              </>
            )}
            <DropdownMenuGroup>
              <DropdownMenuLabel>Websites</DropdownMenuLabel>
              {websites.map((website) => (
                <DropdownMenuItem key={website.id} render={<Link to="/$site/pages" params={{ site: website.name }} />}>
                  <IconWorld />
                  <span className="truncate">{website.title}</span>
                  <span className="ml-auto flex items-center gap-1.5">
                    {website.hidden && <Badge variant="secondary">Hidden</Badge>}
                    {website.id === current?.id && <IconCheck />}
                  </span>
                </DropdownMenuItem>
              ))}
              {!websites.length && <DropdownMenuItem disabled>No websites</DropdownMenuItem>}
            </DropdownMenuGroup>
          </DropdownMenuContent>
        </DropdownMenu>
      </SidebarMenuItem>
    </SidebarMenu>
  )
}
