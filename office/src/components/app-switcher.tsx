import { useSuspenseQuery } from "@tanstack/react-query"
import { Link } from "@tanstack/react-router"
import { IconArrowUpRight, IconCheck, IconSelector } from "@tabler/icons-react"

import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu"
import { SidebarMenu, SidebarMenuButton, SidebarMenuItem } from "@/components/ui/sidebar"
import { apps, type AppEntry } from "@/data"
import { icons } from "@/lib/icons"
import { officeQueryOptions, type Office } from "@/lib/office"

/** Where an entry of src/data/apps.json goes: null for Office itself, or Core's link */
function hrefOf(entry: AppEntry, office: Office) {
  return entry.app === "office" ? null : (office.links[entry.app] ?? null)
}

/**
 * Site logo and name at the top of the sidebar. A dropdown switches between Office, the PWA,
 * the CMS and the System panel (src/data/apps.json); entries Core doesn't offer are left out, and
 * with nothing to switch to it is a plain link to the dashboard.
 */
export function AppSwitcher() {
  const { data: office } = useSuspenseQuery(officeQueryOptions)

  const others = apps.items.filter((entry) => entry.app !== "office" && hrefOf(entry, office))
  const visible = apps.items.filter((entry) => entry.app === "office" || hrefOf(entry, office))

  const brand = (
    <>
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
    </>
  )

  if (!others.length) {
    return (
      <SidebarMenu>
        <SidebarMenuItem>
          <SidebarMenuButton size="lg" render={<Link to="/" />}>
            {brand}
          </SidebarMenuButton>
        </SidebarMenuItem>
      </SidebarMenu>
    )
  }

  return (
    <SidebarMenu>
      <SidebarMenuItem>
        <DropdownMenu>
          <DropdownMenuTrigger
            render={<SidebarMenuButton size="lg" className="aria-expanded:bg-sidebar-accent" />}
          >
            {brand}
            <IconSelector className="ml-auto" />
          </DropdownMenuTrigger>
          <DropdownMenuContent
            className="w-(--anchor-width) min-w-56"
            side="bottom"
            align="start"
            sideOffset={8}
          >
            <DropdownMenuGroup>
              {visible.map((entry) => {
                const EntryIcon = icons[entry.icon]
                const href = hrefOf(entry, office)
                const current = href === null
                return (
                  <DropdownMenuItem
                    key={entry.app}
                    className="gap-2 p-2"
                    render={current ? <Link to="/" /> : <a href={href ?? undefined} target="_blank" rel="noopener" />}
                  >
                    <div className="flex size-8 shrink-0 items-center justify-center rounded-md border bg-background">
                      <EntryIcon />
                    </div>
                    <div className="grid flex-1 leading-tight">
                      <span className="truncate font-medium text-foreground">{entry.label}</span>
                      {entry.description && (
                        <span className="truncate text-xs text-muted-foreground">{entry.description}</span>
                      )}
                    </div>
                    {current ? (
                      <IconCheck className="ml-auto" aria-label="Current app" />
                    ) : (
                      <IconArrowUpRight className="ml-auto text-muted-foreground" aria-label="Opens in a new tab" />
                    )}
                  </DropdownMenuItem>
                )
              })}
            </DropdownMenuGroup>
          </DropdownMenuContent>
        </DropdownMenu>
      </SidebarMenuItem>
    </SidebarMenu>
  )
}
