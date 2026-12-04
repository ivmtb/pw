import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { Link, useNavigate } from "@tanstack/react-router"
import { Fragment, useState } from "react"
import { IconMoon, IconSelector, IconSun } from "@tabler/icons-react"

import { ConnectedAppsDialog } from "@/components/connected-apps-dialog"
import { useTheme } from "@/components/theme-provider"
import { Avatar, AvatarFallback } from "@/components/ui/avatar"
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
import { toast } from "@/components/ui/toast"
import { userMenu, type UserMenuItem } from "@/data"
import { displayName, hasPermission, initials, logout, meQueryOptions } from "@/lib/auth"
import { icons } from "@/lib/icons"
import { useCurrentWebsite, websitesQueryOptions } from "@/lib/cms"
import { shellQueryOptions } from "@/lib/framework"

/**
 * User menu at the bottom of the sidebar. Entries come from src/data/user-menu.json: Website
 * settings for admins of the current website, the ProcessWire admin links when Core offers
 * them (GET /api/framework/office/), theme and log out.
 */
export function NavUser() {
  const { theme, setTheme } = useTheme()
  const { data: me } = useQuery(meQueryOptions)
  const { data: shell } = useQuery(shellQueryOptions)
  const website = useCurrentWebsite()
  const current = website
  const { data: websites } = useQuery(websitesQueryOptions)
  const queryClient = useQueryClient()
  const navigate = useNavigate()
  const [appsOpen, setAppsOpen] = useState(false)

  const logoutMutation = useMutation({
    mutationFn: logout,
    onSuccess: async () => {
      queryClient.clear()
      await navigate({ to: "/login" })
      toast.add({ title: "Logged out" })
    },
    onError: () => toast.add({ title: "Couldn't log out", description: "Try again.", type: "error" }),
  })

  const name = displayName(me)
  const email = me?.user?.email ?? ""
  const isDark =
    theme === "dark" || (theme === "system" && window.matchMedia("(prefers-color-scheme: dark)").matches)

  /** One entry of src/data/user-menu.json; entries Core doesn't offer render nothing */
  function renderItem(item: UserMenuItem, index: number) {
    switch (item.type) {
      case "website-settings": {
        if (website?.role !== "admin") return null
        const ItemIcon = icons[item.icon]
        return (
          <DropdownMenuItem key={index} render={<Link to="/$site/settings" params={{ site: website.name }} />}>
            <ItemIcon />
            {item.label}
          </DropdownMenuItem>
        )
      }
      case "external": {
        const href = shell?.links[item.link]
        if (!href) return null
        const ItemIcon = icons[item.icon]
        return (
          <DropdownMenuItem key={index} render={<a href={href} target="_blank" rel="noopener" />}>
            <ItemIcon />
            {item.label}
          </DropdownMenuItem>
        )
      }
      case "connected-apps": {
        if (!hasPermission(me, "cms-mcp-use")) return null
        const ItemIcon = icons[item.icon]
        return (
          <DropdownMenuItem key={index} onClick={() => setAppsOpen(true)}>
            <ItemIcon />
            {item.label}
          </DropdownMenuItem>
        )
      }
      case "theme":
        return (
          <DropdownMenuItem key={index} onClick={() => setTheme(isDark ? "light" : "dark")}>
            {isDark ? <IconSun /> : <IconMoon />}
            {isDark ? "Light mode" : "Dark mode"}
          </DropdownMenuItem>
        )
      case "logout": {
        const ItemIcon = icons[item.icon]
        return (
          <DropdownMenuItem key={index} disabled={logoutMutation.isPending} onClick={() => logoutMutation.mutate()}>
            <ItemIcon />
            {item.label}
          </DropdownMenuItem>
        )
      }
    }
  }

  return (
    <SidebarMenu>
      <SidebarMenuItem>
        <DropdownMenu>
          <DropdownMenuTrigger
            render={
              <SidebarMenuButton size="lg" className="aria-expanded:bg-sidebar-accent" />
            }
          >
            <Avatar className="size-8 rounded-md">
              <AvatarFallback className="rounded-md">{initials(name)}</AvatarFallback>
            </Avatar>
            <div className="grid flex-1 text-left leading-tight">
              <span className="truncate font-medium">{name}</span>
              <span className="truncate text-xs text-sidebar-foreground/70">{email}</span>
            </div>
            <IconSelector className="ml-auto" />
          </DropdownMenuTrigger>
          <DropdownMenuContent className="w-(--anchor-width) min-w-56" side="top" align="start" sideOffset={8}>
            <DropdownMenuGroup>
              <DropdownMenuLabel>
                <div className="flex flex-col">
                  <span className="truncate font-medium text-foreground">{name}</span>
                  <span className="truncate">{email}</span>
                </div>
              </DropdownMenuLabel>
            </DropdownMenuGroup>
            {userMenu.groups.map((group, index) => (
              <Fragment key={index}>
                <DropdownMenuSeparator />
                <DropdownMenuGroup>{group.map(renderItem)}</DropdownMenuGroup>
              </Fragment>
            ))}
          </DropdownMenuContent>
        </DropdownMenu>
      </SidebarMenuItem>
      <ConnectedAppsDialog
        open={appsOpen}
        onOpenChange={setAppsOpen}
        canSeeAll={!!me?.access?.isSuperuser}
        // The current website first, then the user's other websites
        servers={(websites ?? [])
          .filter((w) => w.mcpUrl)
          .sort((a, b) => (a.id === current?.id ? -1 : b.id === current?.id ? 1 : 0))
          .map((w) => ({ title: w.title, url: w.mcpUrl! }))}
        oauth={!!shell?.mcp?.oauth}
      />
    </SidebarMenu>
  )
}
