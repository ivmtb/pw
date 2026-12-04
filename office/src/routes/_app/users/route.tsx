import { createFileRoute, notFound, Outlet } from "@tanstack/react-router"

import { USER_ADMIN_PERMISSION } from "@/features/users/api"
import { hasPermission, meQueryOptions } from "@/lib/auth"

/** /users/… : user management, for people with `user-admin` (Core checks it on every call). */
export const Route = createFileRoute("/_app/users")({
  staticData: { title: "Users" },
  beforeLoad: async ({ context }) => {
    const me = await context.queryClient.ensureQueryData(meQueryOptions)
    if (!hasPermission(me, USER_ADMIN_PERMISSION)) throw notFound()
  },
  component: Outlet,
})
