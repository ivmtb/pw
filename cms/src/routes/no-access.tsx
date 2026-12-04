import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { createFileRoute, redirect, useNavigate } from "@tanstack/react-router"
import { IconArrowUpRight, IconLock } from "@tabler/icons-react"

import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from "@/components/ui/card"
import { Spinner } from "@/components/ui/spinner"
import { hasPermission, logout, meQueryOptions } from "@/lib/auth"
import { shellQueryOptions } from "@/lib/framework"

/** The permission a user needs to use this app at all (Core: role cms-user) */
export const APP_PERMISSION = "cms-use"

/**
 * Signed in, but without cms-use: this app is closed to the user, whatever else they may do.
 * Links to the apps Core says they can use, and Log out.
 */
export const Route = createFileRoute("/no-access")({
  beforeLoad: async ({ context }) => {
    const me = await context.queryClient.ensureQueryData(meQueryOptions)
    if (!me.authenticated) throw redirect({ to: "/login" })
    if (hasPermission(me, APP_PERMISSION)) throw redirect({ to: "/" })
  },
  component: NoAccessPage,
})

function NoAccessPage() {
  const queryClient = useQueryClient()
  const navigate = useNavigate()
  const { data: shell } = useQuery(shellQueryOptions)
  const out = useMutation({
    mutationFn: logout,
    onSuccess: async () => {
      queryClient.clear()
      await navigate({ to: "/login" })
    },
  })
  const apps = [
    { key: "office", label: "Office", href: shell?.links.office },
    { key: "admin", label: "System panel", href: shell?.links.admin },
  ].filter((a): a is { key: string; label: string; href: string } => typeof a.href === "string" && !!a.href)

  return (
    <main className="flex min-h-svh items-center justify-center bg-background p-4">
      <Card className="w-full max-w-sm">
        <CardHeader>
          <CardTitle className="flex items-center gap-2 text-lg">
            <IconLock className="size-5 text-muted-foreground" aria-hidden="true" />
            No access to the CMS
          </CardTitle>
          <CardDescription>Your account can't use the CMS. Ask an administrator if you need it.</CardDescription>
        </CardHeader>
        {apps.length > 0 && (
          <CardContent className="flex flex-col gap-2">
            {apps.map((a) => (
              <Button key={a.key} variant="outline" className="justify-between" nativeButton={false} render={<a href={a.href} />}>
                Open {a.label}
                <IconArrowUpRight data-icon="inline-end" />
              </Button>
            ))}
          </CardContent>
        )}
        <CardFooter className="justify-end">
          <Button variant="ghost" disabled={out.isPending} onClick={() => out.mutate()}>
            {out.isPending && <Spinner data-icon="inline-start" />}
            Log out
          </Button>
        </CardFooter>
      </Card>
    </main>
  )
}
