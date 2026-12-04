import type { ReactNode } from "react"
import { useSuspenseQuery } from "@tanstack/react-query"
import { createFileRoute } from "@tanstack/react-router"

import { PageHeader } from "@/components/page-header"
import { Avatar, AvatarFallback } from "@/components/ui/avatar"
import { Badge } from "@/components/ui/badge"
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card"
import { displayName, initials, meQueryOptions } from "@/lib/auth"
import { formatDate } from "@/lib/format"

export const Route = createFileRoute("/_app/profile")({
  staticData: { title: "Profile" },
  component: ProfilePage,
})

/** A text user field (Framework migrations: first_name, last_name, phone), or "" when empty. */
function text(value: unknown) {
  return typeof value === "string" ? value : ""
}

function ProfilePage() {
  const { data: me } = useSuspenseQuery(meQueryOptions)
  const user = me.user!
  const access = me.access!
  const name = displayName(me)
  const roles = access.roles.filter((role) => role !== "guest")
  const phone = text(user.fields.phone)

  const details: [string, ReactNode][] = [
    ["First name", text(user.fields.first_name)],
    ["Last name", text(user.fields.last_name)],
    [
      "Email",
      user.email && (
        <a href={`mailto:${user.email}`} className="hover:underline">
          {user.email}
        </a>
      ),
    ],
    [
      "Phone",
      phone && (
        <a
          href={`tel:${phone.replace(/[^\d+]/g, "")}`}
          className="tabular-nums hover:underline"
        >
          {phone}
        </a>
      ),
    ],
    ["User name", user.name],
    ["Language", user.language?.title],
    [
      "Member since",
      <span className="tabular-nums">{formatDate(user.created)}</span>,
    ],
  ]

  return (
    <>
      <PageHeader
        title="Profile"
        description="Your account. Your administrator manages your details and roles."
      />
      <div className="grid items-start gap-4 lg:grid-cols-3">
        <Card className="lg:col-span-2">
          <CardHeader className="flex flex-row items-center gap-3">
            <Avatar className="size-12 rounded-lg">
              <AvatarFallback className="rounded-lg text-base">
                {initials(name)}
              </AvatarFallback>
            </Avatar>
            <div className="flex min-w-0 flex-col gap-1">
              <CardTitle className="truncate">{name}</CardTitle>
              <CardDescription className="truncate">
                {user.email}
              </CardDescription>
            </div>
          </CardHeader>
          <CardContent>
            <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm sm:grid-cols-[auto_1fr_auto_1fr]">
              {details.map(([label, value]) => (
                <div key={label} className="contents">
                  <dt className="text-muted-foreground">{label}</dt>
                  <dd className="min-w-0 truncate">
                    {value || <span className="text-muted-foreground">—</span>}
                  </dd>
                </div>
              ))}
            </dl>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Roles</CardTitle>
            <CardDescription>
              {access.isSuperuser
                ? "Superuser: full access to everything."
                : "Roles decide what you can see and change."}
            </CardDescription>
          </CardHeader>
          <CardContent>
            {roles.length || access.isSuperuser ? (
              <ul className="flex flex-wrap gap-1.5">
                {access.isSuperuser && (
                  <li>
                    <Badge>superuser</Badge>
                  </li>
                )}
                {roles
                  .filter((role) => role !== "superuser")
                  .map((role) => (
                    <li key={role}>
                      <Badge variant="secondary">{role}</Badge>
                    </li>
                  ))}
              </ul>
            ) : (
              <p className="text-sm text-muted-foreground">No roles.</p>
            )}
          </CardContent>
        </Card>
      </div>
    </>
  )
}
