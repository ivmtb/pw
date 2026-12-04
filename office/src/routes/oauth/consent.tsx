import { useMutation, useQuery } from "@tanstack/react-query"
import { createFileRoute, redirect } from "@tanstack/react-router"
import { IconAlertTriangle, IconPlugConnected } from "@tabler/icons-react"
import { z } from "zod"

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from "@/components/ui/card"
import { Skeleton } from "@/components/ui/skeleton"
import { Spinner } from "@/components/ui/spinner"
import { api, ApiError } from "@/lib/api"
import { meQueryOptions } from "@/lib/auth"

/**
 * OAuth consent (Core's Oauth module): an app such as Claude asks to connect to an MCP server
 * as the signed-in user. Core sends the browser here with ?request=; the answer sends it back
 * to the app. Open to any signed-in user (no app permission needed): Core checks that the
 * user may use that MCP server before it issues a code.
 */
const requestSchema = z.object({
  client: z.object({ name: z.string(), uri: z.string().nullable(), redirectHost: z.string().nullable() }),
  server: z.object({ id: z.string(), title: z.string(), app: z.string(), url: z.string() }),
  user: z.object({ name: z.string() }),
  allowed: z.boolean(),
  expires: z.string(),
})

export const Route = createFileRoute("/oauth/consent")({
  validateSearch: z.object({ request: z.string().regex(/^[a-f0-9]{48}$/).catch("") }),
  beforeLoad: async ({ context, location }) => {
    const me = await context.queryClient.ensureQueryData(meQueryOptions)
    if (!me.authenticated) throw redirect({ to: "/login", search: { redirect: location.href } })
  },
  component: ConsentPage,
})

function ConsentPage() {
  const { request } = Route.useSearch()
  const { data, error, isPending } = useQuery({
    queryKey: ["oauth", "request", request],
    queryFn: () => api.get(`/api/oauth/requests/${request}/`, requestSchema),
    enabled: !!request,
    retry: false,
  })
  const decide = useMutation({
    mutationFn: (approve: boolean) => api.post(`/api/oauth/requests/${request}/`, { approve }, z.object({ redirect: z.string() })),
    // Back to the app, with a code or the refusal
    onSuccess: ({ redirect }) => window.location.assign(redirect),
  })

  const isWebsite = data?.server.app === "cms"
  const scope = isWebsite
    ? `read and change the pages, collection items and menus of ${data?.server.title}`
    : `use the application's tools on ${data?.server.title}`

  return (
    <main className="flex min-h-svh items-center justify-center bg-background p-4">
      <Card className="w-full max-w-md">
        {!request || error ? (
          <CardHeader>
            <CardTitle className="text-lg">This request can't be used</CardTitle>
            <CardDescription>
              {error instanceof ApiError ? error.message : "The link is incomplete."} Start the connection again from the app.
            </CardDescription>
          </CardHeader>
        ) : isPending || !data ? (
          <CardContent className="flex flex-col gap-3 py-6">
            <Skeleton className="h-6 w-2/3" />
            <Skeleton className="h-16 w-full" />
          </CardContent>
        ) : (
          <>
            <CardHeader>
              <CardTitle className="flex items-center gap-2 text-lg">
                <IconPlugConnected className="size-5 text-primary" aria-hidden="true" />
                Connect {data.client.name}?
              </CardTitle>
              <CardDescription>
                {data.client.name} wants to {scope}, as you ({data.user.name}).
              </CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-3 text-sm">
              <dl className="flex flex-col gap-2">
                <div className="flex justify-between gap-3">
                  <dt className="text-muted-foreground">Returns to</dt>
                  <dd className="truncate font-mono text-xs">{data.client.redirectHost}</dd>
                </div>
                <div className="flex justify-between gap-3">
                  <dt className="text-muted-foreground">Server</dt>
                  <dd className="truncate font-mono text-xs">{data.server.url}</dd>
                </div>
              </dl>
              <p className="text-muted-foreground">
                Only allow apps you trust. Everything it does is recorded as you. You can disconnect it at any time.
              </p>
              {!data.allowed && (
                <Alert variant="destructive">
                  <IconAlertTriangle />
                  <AlertTitle>Your account can't connect apps here</AlertTitle>
                  <AlertDescription>Ask an administrator for access to {data.server.title}'s AI connections.</AlertDescription>
                </Alert>
              )}
              {decide.error && (
                <Alert variant="destructive">
                  <AlertDescription>{decide.error instanceof ApiError ? decide.error.message : "Something went wrong. Try again."}</AlertDescription>
                </Alert>
              )}
            </CardContent>
            <CardFooter className="justify-end gap-2">
              <Button variant="outline" disabled={decide.isPending} onClick={() => decide.mutate(false)}>
                Deny
              </Button>
              {data.allowed && (
                <Button disabled={decide.isPending} onClick={() => decide.mutate(true)}>
                  {decide.isPending && <Spinner data-icon="inline-start" />}
                  Allow
                </Button>
              )}
            </CardFooter>
          </>
        )}
      </Card>
    </main>
  )
}
