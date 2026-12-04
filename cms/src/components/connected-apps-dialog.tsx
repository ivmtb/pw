import { useState } from "react"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { IconCheck, IconCopy, IconHelpCircle, IconPlugConnected } from "@tabler/icons-react"
import { z } from "zod"

import { Button } from "@/components/ui/button"
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog"
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from "@/components/ui/sheet"
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@/components/ui/empty"
import { Skeleton } from "@/components/ui/skeleton"
import { Switch } from "@/components/ui/switch"
import { toast } from "@/components/ui/toast"
import { api, ApiError } from "@/lib/api"
import { formatDateTime } from "@/lib/format"

/**
 * AI apps connected with OAuth (Core's Oauth module: GET/DELETE /api/oauth/connections/): which
 * app, to which MCP server, when connected and last used, and Disconnect. Superusers can show
 * everyone's. Shared by Office and the CMS (copied, keep in sync).
 */
const connectionSchema = z.object({
  id: z.number(),
  app: z.string(),
  appUri: z.string().nullable(),
  server: z.string(),
  serverId: z.string().nullable(),
  user: z.string().nullable(),
  connected: z.string(),
  lastUsed: z.string().nullable(),
})
type Connection = z.infer<typeof connectionSchema>

export const connectionsKeys = { all: ["oauth", "connections"] as const }

/** A server address with a copy button */
function CopyField({ label, value }: { label: string; value: string }) {
  const [copied, setCopied] = useState(false)
  return (
    <div className="flex flex-col gap-1">
      <span className="text-xs text-muted-foreground">{label}</span>
      <div className="flex items-center gap-2 rounded-md border bg-muted/40 py-1 pr-1 pl-3">
        <code className="min-w-0 flex-1 truncate text-xs">{value}</code>
        <Button
          variant="ghost"
          size="icon-sm"
          aria-label={`Copy ${label}`}
          onClick={async () => {
            try {
              await navigator.clipboard.writeText(value)
              setCopied(true)
              setTimeout(() => setCopied(false), 2000)
            } catch {
              toast.add({ title: "Couldn't copy", description: "Select the address and copy it by hand.", type: "error" })
            }
          }}
        >
          {copied ? <IconCheck /> : <IconCopy />}
        </Button>
      </div>
    </div>
  )
}

/** How to connect an AI app, for people who aren't technical: address, a few clicks, Allow */
function ConnectSteps({ servers, oauth, kind }: { servers: { title: string; url: string }[]; oauth: boolean; kind: "website" | "app" }) {
  const [assistant, setAssistant] = useState<"claude" | "chatgpt">("claude")
  const first = servers[0]
  const name = (first?.title ?? "site").toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "") || "site"
  const example = kind === "website" ? '"Add a news post about our new opening hours"' : '"Which customers did we add this week?"'
  const steps =
    assistant === "claude"
      ? [
          <>Open <b>claude.ai</b> (or the Claude app) and go to <b>Settings</b>, then <b>Connectors</b>.</>,
          <>Click <b>Add custom connector</b>. Name it <b>{first?.title}</b> and paste the address from step 1. Click <b>Add</b>.</>,
          <>Click <b>Connect</b> next to it.</>,
        ]
      : [
          <>Open <b>chatgpt.com</b> and go to <b>Settings</b>, then <b>Apps &amp; Connectors</b>.</>,
          <>Under <b>Advanced settings</b>, turn on <b>Developer mode</b>, then click <b>Create</b>.</>,
          <>Name it <b>{first?.title}</b>, paste the address from step 1, choose <b>OAuth</b> and confirm.</>,
        ]

  if (!oauth) {
    return (
      <section aria-label="Connect Claude or ChatGPT" className="flex flex-col gap-3 text-sm">
        <p className="text-muted-foreground">Ask your administrator to connect an AI app for you.</p>
        <DeveloperDetails servers={servers} name={name} oauth={false} />
      </section>
    )
  }

  return (
    <section aria-label="Connect Claude or ChatGPT" className="flex flex-col gap-5 text-sm">
      <div className="flex flex-col gap-2">
        <p><b>1.</b> Copy this address:</p>
        {servers.map((server) => (
          <CopyField key={server.url} label={servers.length > 1 ? `Address for ${server.title}` : "Address"} value={server.url} />
        ))}
      </div>
      <div className="flex flex-col gap-2">
        <p><b>2.</b> Add it to your AI app:</p>
        <div role="group" aria-label="AI app" className="flex gap-1">
          {(["claude", "chatgpt"] as const).map((a) => (
            <Button key={a} size="sm" variant={assistant === a ? "secondary" : "ghost"} aria-pressed={assistant === a} onClick={() => setAssistant(a)}>
              {a === "claude" ? "Claude" : "ChatGPT"}
            </Button>
          ))}
        </div>
        <ol className="ml-5 flex list-[lower-alpha] flex-col gap-1.5 text-muted-foreground [&_b]:font-medium [&_b]:text-foreground">
          {steps.map((step, i) => (
            <li key={i}>{step}</li>
          ))}
        </ol>
        {assistant === "chatgpt" && <p className="text-xs text-muted-foreground">Custom connectors need a paid ChatGPT plan.</p>}
      </div>
      <p>
        <b>3.</b> A window of this site opens. Log in and click <b>Allow</b>. Done: the app appears below.
      </p>
      <p className="text-muted-foreground">
        Now just ask, for example {example}. The app works as you, so it can do what you can do here, and nothing more.
      </p>
      <DeveloperDetails servers={servers} name={name} oauth />
    </section>
  )
}

/** Folded: the Claude Code command and, without OAuth, the API key header */
function DeveloperDetails({ servers, name, oauth }: { servers: { title: string; url: string }[]; name: string; oauth: boolean }) {
  const url = servers[0]?.url ?? ""
  return (
    <details className="text-xs text-muted-foreground">
      <summary className="cursor-pointer select-none">For developers</summary>
      <div className="mt-2 flex flex-col gap-2">
        {!oauth && (
          <>
            <p>Connect with a personal API key (edit the user → API key):</p>
            <CopyField label="Header" value="Authorization: Bearer YOUR_API_KEY" />
          </>
        )}
        {!oauth && servers.map((server) => <CopyField key={server.url} label={`MCP server: ${server.title}`} value={server.url} />)}
        <CopyField
          label={oauth ? "Claude Code (then /mcp to sign in)" : "Claude Code"}
          value={`claude mcp add --transport http ${name} ${url}${oauth ? "" : ' --header "Authorization: Bearer YOUR_API_KEY"'}`}
        />
      </div>
    </details>
  )
}

export function ConnectedAppsDialog({
  open,
  onOpenChange,
  canSeeAll,
  servers,
  oauth,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
  /** Superusers: a switch to show everyone's connections */
  canSeeAll: boolean
  /** MCP servers the user may connect apps to (title + URL, from Core) */
  servers: { title: string; url: string }[]
  /** Apps sign in with OAuth (Core's Oauth module); otherwise personal API keys */
  oauth: boolean
}) {
  const queryClient = useQueryClient()
  const [all, setAll] = useState(false)
  const [howTo, setHowTo] = useState(false)
  const { data, error, isPending } = useQuery({
    queryKey: [...connectionsKeys.all, all],
    queryFn: async () => (await api.get("/api/oauth/connections/", z.object({ items: z.array(connectionSchema) }), all ? { all: 1 } : undefined)).items,
    enabled: open,
    retry: false,
  })
  const disconnect = useMutation({
    mutationFn: (c: Connection) => api.delete(`/api/oauth/connections/${c.id}/`),
    onSuccess: async (_, c) => {
      await queryClient.invalidateQueries({ queryKey: connectionsKeys.all })
      toast.add({ title: `${c.app} disconnected` })
    },
    onError: () => toast.add({ title: "Couldn't disconnect the app", description: "Try again.", type: "error" }),
  })
  const notInstalled = error instanceof ApiError && error.status === 404

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Connected apps</DialogTitle>
          <DialogDescription>AI apps (Claude, ChatGPT…) that work on this site as you. Disconnect one to stop it at once.</DialogDescription>
        </DialogHeader>
        {servers.length > 0 && (
          <Button variant="outline" className="self-start" onClick={() => setHowTo(true)}>
            <IconHelpCircle data-icon="inline-start" />
            How to connect Claude or ChatGPT
          </Button>
        )}
        {canSeeAll && !notInstalled && (
          <label className="flex items-center gap-2 text-sm">
            <Switch checked={all} onCheckedChange={setAll} />
            Everyone's connections
          </label>
        )}
        {notInstalled ? null : error ? (
          <p className="text-sm text-destructive">Couldn't load the connections. Try again.</p>
        ) : isPending ? (
          <Skeleton className="h-24 w-full" />
        ) : !data.length ? (
          <Empty className="border">
            <EmptyHeader>
              <EmptyMedia variant="icon">
                <IconPlugConnected />
              </EmptyMedia>
              <EmptyTitle>No connected apps</EmptyTitle>
              <EmptyDescription>
                {oauth ? "Apps you allow appear here." : "Apps connected with an API key don't appear here."}
              </EmptyDescription>
            </EmptyHeader>
          </Empty>
        ) : (
          <ul className="flex flex-col divide-y rounded-lg border">
            {data.map((c) => (
              <li key={c.id} className="flex items-center gap-3 px-3 py-2.5">
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                  <span className="truncate font-medium">{c.app}</span>
                  <span className="truncate text-xs text-muted-foreground">
                    {c.server}
                    {all && c.user ? ` · ${c.user}` : ""}
                  </span>
                  <span className="text-xs text-muted-foreground tabular-nums">
                    Connected {formatDateTime(c.connected)} · {c.lastUsed ? `last used ${formatDateTime(c.lastUsed)}` : "not used yet"}
                  </span>
                </div>
                <Button variant="outline" size="sm" disabled={disconnect.isPending} onClick={() => disconnect.mutate(c)}>
                  Disconnect
                </Button>
              </li>
            ))}
          </ul>
        )}
      </DialogContent>
      {/* The step-by-step guide, in a drawer over the dialog */}
      <Sheet open={howTo} onOpenChange={setHowTo}>
        <SheetContent variant="floating" className="gap-0 overflow-y-auto sm:max-w-md">
          <SheetHeader>
            <SheetTitle>Connect Claude or ChatGPT</SheetTitle>
            <SheetDescription>Three steps, about two minutes.</SheetDescription>
          </SheetHeader>
          <div className="p-4">
            <ConnectSteps servers={servers} oauth={oauth} kind="website" />
          </div>
        </SheetContent>
      </Sheet>
    </Dialog>
  )
}
