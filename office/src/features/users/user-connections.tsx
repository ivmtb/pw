import { useState, type ReactNode } from "react"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { IconCheck, IconCopy, IconKey, IconPlugConnected } from "@tabler/icons-react"

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from "@/components/ui/alert-dialog"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardAction, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@/components/ui/empty"
import { Skeleton } from "@/components/ui/skeleton"
import { Spinner } from "@/components/ui/spinner"
import { toast } from "@/components/ui/toast"
import { ApiError } from "@/lib/api"
import { formatDateTime } from "@/lib/format"
import {
  disconnectUserApp,
  generateUserApiKey,
  revokeUserApiKey,
  userConnectionsQueryOptions,
  userKeys,
  type Connection,
  type UserDetail,
} from "./api"

const errorDescription = (error: Error) =>
  error instanceof ApiError ? error.message : "Check your connection and try again."

/**
 * Connected apps tab of a user's screen: the AI apps they connected with OAuth (Disconnect)
 * and their personal API key for apps and scripts without OAuth (Generate, Revoke).
 * Core: GET /api/user-admin/users/{id}/connections/ and friends.
 */
export function UserConnections({ user }: { user: UserDetail }) {
  const query = useQuery(userConnectionsQueryOptions(user.id))

  if (query.isError) {
    return (
      <Alert variant="destructive">
        <AlertTitle>Couldn't load the connected apps</AlertTitle>
        <AlertDescription>Reload the page. If it keeps failing, check that Core is running.</AlertDescription>
      </Alert>
    )
  }
  if (!query.data) {
    return (
      <div className="flex flex-col gap-4" aria-busy="true">
        <Skeleton className="h-32" />
        <Skeleton className="h-24" />
      </div>
    )
  }

  const { oauth, apps, apiKey } = query.data
  return (
    <div className="flex flex-col gap-4">
      {oauth && <AppsCard user={user} apps={apps} />}
      {apiKey.available && <ApiKeyCard user={user} active={apiKey.active} />}
      {!oauth && !apiKey.available && (
        <Empty>
          <EmptyHeader>
            <EmptyTitle>AI connections aren't set up</EmptyTitle>
            <EmptyDescription>Ask a developer to set up OAuth or API keys in Core.</EmptyDescription>
          </EmptyHeader>
        </Empty>
      )}
    </div>
  )
}

function AppsCard({ user, apps }: { user: UserDetail; apps: Connection[] }) {
  const queryClient = useQueryClient()
  const [disconnecting, setDisconnecting] = useState<Connection | null>(null)

  const disconnect = useMutation({
    mutationFn: (app: Connection) => disconnectUserApp(user.id, app.id),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: userKeys.connections(user.id) })
      toast.add({ title: "App disconnected", type: "success" })
      setDisconnecting(null)
    },
    onError: (error) => toast.add({ title: "Couldn't disconnect the app", description: errorDescription(error), type: "error" }),
  })

  return (
    <Card>
      <CardHeader>
        <CardTitle>AI apps</CardTitle>
        <CardDescription>Apps such as Claude or ChatGPT they connected and approved. They act as this user.</CardDescription>
      </CardHeader>
      <CardContent>
        {apps.length ? (
          <ul className="flex flex-col divide-y">
            {apps.map((app) => (
              <li key={app.id} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-3 first:pt-0 last:pb-0">
                <div className="flex min-w-0 flex-col gap-0.5">
                  <span className="truncate font-medium">{app.app}</span>
                  <span className="text-muted-foreground">
                    {app.server} · connected {formatDateTime(app.connected)}
                    {app.lastUsed ? ` · last used ${formatDateTime(app.lastUsed)}` : " · not used yet"}
                  </span>
                </div>
                <Button variant="outline" size="sm" onClick={() => setDisconnecting(app)}>
                  Disconnect
                </Button>
              </li>
            ))}
          </ul>
        ) : (
          <Empty className="p-6">
            <EmptyHeader>
              <EmptyMedia variant="icon">
                <IconPlugConnected />
              </EmptyMedia>
              <EmptyTitle>No connected apps</EmptyTitle>
              <EmptyDescription>Apps appear here once they connect an AI app and approve it.</EmptyDescription>
            </EmptyHeader>
          </Empty>
        )}
      </CardContent>

      <Confirm
        open={!!disconnecting}
        onOpenChange={(open) => !open && setDisconnecting(null)}
        title={`Disconnect ${disconnecting?.app ?? "the app"}?`}
        description="It stops working at once. To use it again, they connect and approve it again."
        action="Disconnect app"
        pending={disconnect.isPending}
        onConfirm={() => disconnecting && disconnect.mutate(disconnecting)}
      />
    </Card>
  )
}

function ApiKeyCard({ user, active }: { user: UserDetail; active: boolean }) {
  const queryClient = useQueryClient()
  const [confirm, setConfirm] = useState<"generate" | "revoke" | null>(null)
  const [newKey, setNewKey] = useState<string | null>(null)
  const refresh = () => queryClient.invalidateQueries({ queryKey: userKeys.connections(user.id) })

  const generate = useMutation({
    mutationFn: () => generateUserApiKey(user.id),
    onSuccess: async ({ key }) => {
      setNewKey(key)
      setConfirm(null)
      await refresh()
      toast.add({ title: "API key generated", type: "success" })
    },
    onError: (error) => toast.add({ title: "Couldn't generate the key", description: errorDescription(error), type: "error" }),
  })

  const revoke = useMutation({
    mutationFn: () => revokeUserApiKey(user.id),
    onSuccess: async () => {
      setNewKey(null)
      setConfirm(null)
      await refresh()
      toast.add({ title: "API key revoked", type: "success" })
    },
    onError: (error) => toast.add({ title: "Couldn't revoke the key", description: errorDescription(error), type: "error" }),
  })

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          API key
          {active ? <Badge>Active</Badge> : <Badge variant="outline">None</Badge>}
        </CardTitle>
        <CardDescription>
          For AI apps and scripts that can't sign in with OAuth (Claude Code, Cursor, scripts). It acts as this user.
        </CardDescription>
        <CardAction className="flex gap-2">
          {active && (
            <Button variant="outline" size="sm" onClick={() => setConfirm("revoke")}>
              Revoke
            </Button>
          )}
          <Button variant="outline" size="sm" onClick={() => (active ? setConfirm("generate") : generate.mutate())} disabled={generate.isPending}>
            {generate.isPending ? <Spinner data-icon="inline-start" /> : <IconKey data-icon="inline-start" />}
            {active ? "New key" : "Generate key"}
          </Button>
        </CardAction>
      </CardHeader>
      {newKey && (
        <CardContent>
          <Alert>
            <AlertTitle>Copy the key now</AlertTitle>
            <AlertDescription className="flex flex-col gap-2">
              It's shown only this once. Give it to whoever sets up the app, over a safe channel.
              <CopyKey value={newKey} />
            </AlertDescription>
          </Alert>
        </CardContent>
      )}

      <Confirm
        open={confirm === "generate"}
        onOpenChange={(open) => !open && setConfirm(null)}
        title="Replace the API key?"
        description="The current key stops working at once. Apps using it need the new key."
        action="Generate new key"
        pending={generate.isPending}
        onConfirm={() => generate.mutate()}
      />
      <Confirm
        open={confirm === "revoke"}
        onOpenChange={(open) => !open && setConfirm(null)}
        title="Revoke the API key?"
        description="Apps and scripts using it stop working at once."
        action="Revoke key"
        pending={revoke.isPending}
        onConfirm={() => revoke.mutate()}
      />
    </Card>
  )
}

function CopyKey({ value }: { value: string }) {
  const [copied, setCopied] = useState(false)
  return (
    <div className="flex items-center gap-2 rounded-md border bg-muted/40 py-1 pr-1 pl-3">
      <code className="min-w-0 flex-1 truncate text-xs text-foreground">{value}</code>
      <Button
        variant="ghost"
        size="icon-sm"
        aria-label="Copy API key"
        onClick={async () => {
          try {
            await navigator.clipboard.writeText(value)
            setCopied(true)
            setTimeout(() => setCopied(false), 2000)
          } catch {
            toast.add({ title: "Couldn't copy", description: "Select the key and copy it by hand.", type: "error" })
          }
        }}
      >
        {copied ? <IconCheck /> : <IconCopy />}
      </Button>
    </div>
  )
}

function Confirm({
  open,
  onOpenChange,
  title,
  description,
  action,
  pending,
  onConfirm,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
  title: string
  description: ReactNode
  action: string
  pending: boolean
  onConfirm: () => void
}) {
  return (
    <AlertDialog open={open} onOpenChange={onOpenChange}>
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>{title}</AlertDialogTitle>
          <AlertDialogDescription>{description}</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>Cancel</AlertDialogCancel>
          <AlertDialogAction variant="destructive" disabled={pending} onClick={onConfirm}>
            {pending && <Spinner data-icon="inline-start" />}
            {action}
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  )
}
