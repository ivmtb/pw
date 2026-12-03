import { createFileRoute, Outlet, redirect } from "@tanstack/react-router"

import { AppHeader } from "@/components/app-header"
import { AppSidebar } from "@/components/app-sidebar"
import { HeaderActionsProvider } from "@/components/header-actions"
import { SidebarInset, SidebarProvider } from "@/components/ui/sidebar"
import { meQueryOptions } from "@/lib/auth"
import { officeQueryOptions } from "@/lib/office"

/** Layout for every signed-in page: sidebar + header + page. Guests go to /login. */
export const Route = createFileRoute("/_app")({
  beforeLoad: async ({ context, location }) => {
    const me = await context.queryClient.ensureQueryData(meQueryOptions)
    if (!me.authenticated) {
      throw redirect({ to: "/login", search: { redirect: location.href } })
    }
  },
  loader: ({ context }) => context.queryClient.ensureQueryData(officeQueryOptions),
  component: AppLayout,
})

function AppLayout() {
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
