import { useState } from "react"
import { useSuspenseQuery } from "@tanstack/react-query"
import { createFileRoute, notFound, stripSearchParams } from "@tanstack/react-router"
import { IconPlayerPause, IconPlayerPlay, IconTrash } from "@tabler/icons-react"
import { z } from "zod"

import { PageHeader } from "@/components/page-header"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs"
import { userDisplayName, userQueryOptions, userTabs, type User, type UserTab } from "@/features/users/api"
import { UserConnections } from "@/features/users/user-connections"
import { UserForm } from "@/features/users/user-form"
import { UserRolesForm } from "@/features/users/user-roles-form"
import { DeleteUserDialog, ToggleActiveDialog } from "@/features/users/user-status-dialogs"
import { ApiError } from "@/lib/api"
import { formatDate } from "@/lib/format"

/** The open tab lives in the URL: /users/12?tab=roles (adding a user lands on Roles) */
const searchSchema = z.object({ tab: z.enum(userTabs).default("details").catch("details") })

/** A user's screen: Details | Roles | Connected apps tabs, with Deactivate and Delete. */
export const Route = createFileRoute("/_app/users/$id")({
  staticData: { title: "Edit user" },
  params: { parse: ({ id }) => ({ id: Number(id) }), stringify: ({ id }) => ({ id: String(id) }) },
  validateSearch: searchSchema,
  search: { middlewares: [stripSearchParams({ tab: "details" as const })] },
  loader: async ({ context, params }) => {
    if (!Number.isInteger(params.id) || params.id <= 0) throw notFound()
    try {
      await context.queryClient.ensureQueryData(userQueryOptions(params.id))
    } catch (error) {
      if (error instanceof ApiError && error.status === 404) throw notFound()
      throw error
    }
  },
  component: EditUserPage,
})

function EditUserPage() {
  const { id } = Route.useParams()
  const { tab } = Route.useSearch()
  const navigate = Route.useNavigate()
  const { data: user } = useSuspenseQuery(userQueryOptions(id))

  const [toggling, setToggling] = useState<User | null>(null)
  const [deleting, setDeleting] = useState<User | null>(null)

  return (
    <>
      <PageHeader
        title={userDisplayName(user)}
        description={
          <span className="flex flex-wrap items-center gap-2">
            {user.active ? <Badge>Active</Badge> : <Badge variant="outline">Inactive</Badge>}
            {user.isSelf && <Badge variant="secondary">You</Badge>}
            <span>Added {formatDate(user.created)}</span>
          </span>
        }
        actions={
          <>
            {user.access.roles && (
              <Button variant="outline" onClick={() => setToggling(user)}>
                {user.active ? <IconPlayerPause data-icon="inline-start" /> : <IconPlayerPlay data-icon="inline-start" />}
                {user.active ? "Deactivate" : "Activate"}
              </Button>
            )}
            {user.access.delete && (
              <Button variant="outline" onClick={() => setDeleting(user)}>
                <IconTrash data-icon="inline-start" />
                Delete
              </Button>
            )}
          </>
        }
      />

      {user.access.edit ? (
        <Tabs
          value={tab}
          onValueChange={(next: UserTab) => navigate({ search: { tab: next }, replace: true })}
          className="max-w-3xl gap-4"
        >
          <TabsList>
            <TabsTrigger value="details">Details</TabsTrigger>
            <TabsTrigger value="roles">Roles</TabsTrigger>
            <TabsTrigger value="apps">Connected apps</TabsTrigger>
          </TabsList>
          <TabsContent value="details">
            <UserForm user={user} />
          </TabsContent>
          <TabsContent value="roles">
            <UserRolesForm user={user} />
          </TabsContent>
          <TabsContent value="apps">
            <UserConnections user={user} />
          </TabsContent>
        </Tabs>
      ) : (
        <Card className="max-w-3xl">
          <CardHeader>
            <CardTitle>You can't change this user</CardTitle>
            <CardDescription>Ask a developer if their account needs changes.</CardDescription>
          </CardHeader>
        </Card>
      )}

      <ToggleActiveDialog user={toggling} onOpenChange={(open) => !open && setToggling(null)} />
      <DeleteUserDialog
        user={deleting}
        onOpenChange={(open) => !open && setDeleting(null)}
        onDeleted={() => navigate({ to: "/users", search: {} })}
      />
    </>
  )
}
