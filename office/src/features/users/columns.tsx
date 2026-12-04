import { Link } from "@tanstack/react-router"
import { IconDots, IconPencil, IconPlayerPause, IconPlayerPlay, IconShieldCheck, IconTrash } from "@tabler/icons-react"

import { columnHelper } from "@/components/data-table"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu"
import { formatDate } from "@/lib/format"
import { roleLabel, userDisplayName, type User } from "./api"

const helper = columnHelper<User>()

/** Grid columns. Sortable column ids are UserAdmin sort keys (name, email, last_name, created). */
export function userColumns(actions: {
  onToggleActive: (user: User) => void
  onDelete: (user: User) => void
}) {
  return helper.columns([
    helper.accessor("name", {
      header: "Name",
      cell: ({ row }) => {
        const user = row.original
        const full = userDisplayName(user)
        return (
          <div className="flex max-w-md min-w-48 flex-col gap-0.5">
            <span className="flex items-center gap-2">
              <Link
                to="/users/$id"
                params={{ id: user.id }}
                className="truncate font-medium underline-offset-4 hover:underline"
              >
                {full}
              </Link>
              {user.isSelf && <Badge variant="secondary">You</Badge>}
            </span>
            {full !== user.name && <span className="truncate text-muted-foreground">{user.name}</span>}
          </div>
        )
      },
    }),
    helper.accessor("email", {
      header: "Email",
      cell: ({ getValue }) => <span className="text-muted-foreground">{getValue()}</span>,
    }),
    helper.accessor("roles", {
      header: "Roles",
      enableSorting: false,
      cell: ({ row }) => {
        const user = row.original
        const badges = user.roles.length ? (
          <span className="flex max-w-sm flex-wrap gap-1">
            {user.roles.map((role) => (
              <Badge key={role} variant="outline">
                {roleLabel(role)}
              </Badge>
            ))}
          </span>
        ) : (
          <span className="text-muted-foreground">No roles</span>
        )
        if (!user.access.edit) return badges
        // Opens the Roles tab of the user's screen
        return (
          <Link
            to="/users/$id"
            params={{ id: user.id }}
            search={{ tab: "roles" }}
            className="-m-1 block rounded-md p-1 hover:bg-muted"
            aria-label={`Roles of ${userDisplayName(user)}`}
          >
            {badges}
          </Link>
        )
      },
    }),
    helper.accessor("active", {
      header: "Status",
      enableSorting: false,
      cell: ({ getValue }) => (getValue() ? <Badge>Active</Badge> : <Badge variant="outline">Inactive</Badge>),
    }),
    helper.accessor("created", {
      header: "Added",
      sortDescFirst: true,
      cell: ({ getValue }) => <span className="text-muted-foreground tabular-nums">{formatDate(getValue())}</span>,
    }),
    helper.display({
      id: "actions",
      header: () => <span className="sr-only">Actions</span>,
      cell: ({ row }) => {
        const user = row.original
        if (!user.access.edit) return null
        return (
          <div className="flex justify-end">
            <DropdownMenu>
              <DropdownMenuTrigger
                render={<Button variant="ghost" size="icon-sm" aria-label={`Actions for ${userDisplayName(user)}`} />}
              >
                <IconDots />
              </DropdownMenuTrigger>
              <DropdownMenuContent align="end" className="w-44">
                <DropdownMenuGroup>
                  <DropdownMenuItem render={<Link to="/users/$id" params={{ id: user.id }} />}>
                    <IconPencil />
                    Edit
                  </DropdownMenuItem>
                  <DropdownMenuItem render={<Link to="/users/$id" params={{ id: user.id }} search={{ tab: "roles" }} />}>
                    <IconShieldCheck />
                    Roles
                  </DropdownMenuItem>
                  {user.access.roles && (
                    <DropdownMenuItem onClick={() => actions.onToggleActive(user)}>
                      {user.active ? <IconPlayerPause /> : <IconPlayerPlay />}
                      {user.active ? "Deactivate" : "Activate"}
                    </DropdownMenuItem>
                  )}
                </DropdownMenuGroup>
                {user.access.delete && (
                  <>
                    <DropdownMenuSeparator />
                    <DropdownMenuGroup>
                      <DropdownMenuItem variant="destructive" onClick={() => actions.onDelete(user)}>
                        <IconTrash />
                        Delete
                      </DropdownMenuItem>
                    </DropdownMenuGroup>
                  </>
                )}
              </DropdownMenuContent>
            </DropdownMenu>
          </div>
        )
      },
    }),
  ])
}
