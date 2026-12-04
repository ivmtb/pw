import { useEffect } from "react"
import { useQuery } from "@tanstack/react-query"
import { createFileRoute, Outlet, redirect } from "@tanstack/react-router"

import { AppHeader } from "@/components/app-header"
import { AppSidebar } from "@/components/app-sidebar"
import { HeaderActionsProvider } from "@/components/header-actions"
import { SidebarInset, SidebarProvider } from "@/components/ui/sidebar"
import { applyAccent } from "@/lib/accent"
import { APP_PERMISSION } from "@/routes/no-access"
import { hasPermission, meQueryOptions } from "@/lib/auth"
import { shellQueryOptions } from "@/lib/framework"
import { websitesQueryOptions } from "@/lib/cms"
import { languagesQueryOptions } from "@/lib/pw"

/** Layout for every signed-in page: sidebar + header + page. Guests go to /login. */
export const Route = createFileRoute("/_app")({
  beforeLoad: async ({ context, location }) => {
    const me = await context.queryClient.ensureQueryData(meQueryOptions)
    if (!me.authenticated) {
      throw redirect({ to: "/login", search: { redirect: location.href } })
    }
    // The app at all needs its permission (role office-user / cms-user), whatever else the user may do
    if (!hasPermission(me, APP_PERMISSION)) throw redirect({ to: "/no-access" })
  },
  loader: ({ context }) =>
    Promise.all([
      context.queryClient.ensureQueryData(websitesQueryOptions),
      context.queryClient.ensureQueryData(languagesQueryOptions),
    ]),
  component: AppLayout,
})

function AppLayout() {
  // The project accent color from Core (kept for the next visit)
  const { data: shell } = useQuery(shellQueryOptions)
  const accent = shell?.theme?.accent
  useEffect(() => {
    if (shell) applyAccent(accent)
  }, [shell, accent])

  return (
    <SidebarProvider>
      <AppSidebar />
      <SidebarInset>
        <HeaderActionsProvider>
          <AppHeader />
          <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
            <Outlet />
          </div>
        </HeaderActionsProvider>
      </SidebarInset>
    </SidebarProvider>
  )
}
