import { useSuspenseQuery } from "@tanstack/react-query"
import { createFileRoute } from "@tanstack/react-router"
import { IconExternalLink } from "@tabler/icons-react"

import { PageHeader } from "@/components/page-header"
import { Avatar, AvatarFallback } from "@/components/ui/avatar"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table"
import { displayName, initials, meQueryOptions } from "@/lib/auth"
import { formatDate } from "@/lib/format"
import { officeQueryOptions } from "@/lib/office"

export const Route = createFileRoute("/_app/profile")({
  staticData: { title: "Profile" },
  component: ProfilePage,
})

const actions = ["view", "edit", "create", "delete"] as const

function ProfilePage() {
  const { data: me } = useSuspenseQuery(meQueryOptions)
  const { data: office } = useSuspenseQuery(officeQueryOptions)
  const user = me.user!
  const access = me.access!
  const name = displayName(me)
  const roles = access.roles.filter((role) => role !== "guest")
  const templates = Object.entries(access.templates).filter(([, t]) => !t.inherited)

  return (
    <>
      <PageHeader
        title="Profile"
        description="Your account and what it can do. Your administrator manages roles."
        actions={
          office.links.profile && (
            <Button
              variant="outline"
              nativeButton={false}
              render={<a href={office.links.profile} target="_blank" rel="noopener" />}
            >
              Edit profile
              <IconExternalLink data-icon="inline-end" />
            </Button>
          )
        }
      />
      <div className="grid items-start gap-4 lg:grid-cols-3">
        <Card>
          <CardHeader className="flex flex-row items-center gap-3">
            <Avatar className="size-12 rounded-lg">
              <AvatarFallback className="rounded-lg text-base">{initials(name)}</AvatarFallback>
            </Avatar>
            <div className="flex min-w-0 flex-col gap-1">
              <CardTitle className="truncate">{name}</CardTitle>
              <CardDescription className="truncate">{user.email}</CardDescription>
            </div>
          </CardHeader>
          <CardContent>
            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-xs">
              <dt className="text-muted-foreground">User name</dt>
              <dd>{user.name}</dd>
              <dt className="text-muted-foreground">Member since</dt>
              <dd className="tabular-nums">{formatDate(user.created)}</dd>
              <dt className="text-muted-foreground">Roles</dt>
              <dd className="flex flex-wrap gap-1">
                {access.isSuperuser && <Badge>Superuser</Badge>}
                {roles.map((role) => (
                  <Badge key={role} variant="secondary">
                    {role}
                  </Badge>
                ))}
                {!access.isSuperuser && !roles.length && <span className="text-muted-foreground">None</span>}
              </dd>
            </dl>
          </CardContent>
        </Card>

        <Card className="lg:col-span-2">
          <CardHeader>
            <CardTitle>Record access</CardTitle>
            <CardDescription>What you can do with each kind of record.</CardDescription>
          </CardHeader>
          <CardContent>
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Record type</TableHead>
                  {actions.map((action) => (
                    <TableHead key={action} className="text-center capitalize">
                      {action}
                    </TableHead>
                  ))}
                </TableRow>
              </TableHeader>
              <TableBody>
                {templates.map(([key, template]) => (
                  <TableRow key={key}>
                    <TableCell className="font-medium">{template.label}</TableCell>
                    {actions.map((action) => (
                      <TableCell key={action} className="text-center">
                        {template[action] ? (
                          <Badge variant="secondary">Yes</Badge>
                        ) : (
                          <span className="text-muted-foreground">No</span>
                        )}
                      </TableCell>
                    ))}
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </CardContent>
        </Card>
      </div>
    </>
  )
}
