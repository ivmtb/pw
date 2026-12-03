import { Link } from "@tanstack/react-router"
import { IconBolt, IconDots, IconPencil, IconTrash } from "@tabler/icons-react"

import { columnHelper } from "@/components/data-table"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu"
import { formatDateTime } from "@/lib/format"
import type { Item } from "./api"

const helper = columnHelper<Item>()

/** Grid columns. `id`s that are sortable must be JsonApi sort keys (title, created, modified). */
export function itemColumns(actions: { onEdit: (item: Item) => void; onDelete: (item: Item) => void }) {
  return helper.columns([
    helper.accessor("title", {
      header: "Title",
      cell: ({ row }) => (
        <div className="flex max-w-xl min-w-48 flex-col gap-0.5">
          <Link
            to="/items/$id"
            params={{ id: row.original.id }}
            className="truncate font-medium underline-offset-4 hover:underline"
          >
            {row.original.title || "Untitled"}
          </Link>
          {row.original.fields.blueprint_summary && (
            <span className="truncate text-muted-foreground">{row.original.fields.blueprint_summary}</span>
          )}
        </div>
      ),
    }),
    helper.accessor("published", {
      header: "Status",
      enableSorting: false,
      cell: ({ getValue }) =>
        getValue() ? <Badge>Published</Badge> : <Badge variant="outline">Draft</Badge>,
    }),
    helper.accessor("created", {
      header: "Created",
      sortDescFirst: true,
      cell: ({ getValue }) => <span className="text-muted-foreground tabular-nums">{formatDateTime(getValue())}</span>,
    }),
    helper.accessor("modified", {
      header: "Changed",
      sortDescFirst: true,
      cell: ({ getValue }) => <span className="text-muted-foreground tabular-nums">{formatDateTime(getValue())}</span>,
    }),
    helper.display({
      id: "actions",
      header: () => <span className="sr-only">Actions</span>,
      cell: ({ row }) => {
        const item = row.original
        if (!item.access.edit && !item.access.delete) return null
        return (
          <div className="flex justify-end">
            <DropdownMenu>
              <DropdownMenuTrigger render={<Button variant="ghost" size="icon-sm" aria-label={`Actions for ${item.title || "untitled item"}`} />}>
                <IconDots />
              </DropdownMenuTrigger>
              <DropdownMenuContent align="end" className="w-40">
                <DropdownMenuGroup>
                  {item.access.edit && (
                    <DropdownMenuItem render={<Link to="/items/$id" params={{ id: item.id }} />}>
                      <IconPencil />
                      Edit
                    </DropdownMenuItem>
                  )}
                  {item.access.edit && (
                    <DropdownMenuItem onClick={() => actions.onEdit(item)}>
                      <IconBolt />
                      Quick edit
                    </DropdownMenuItem>
                  )}
                  {item.access.delete && (
                    <DropdownMenuItem variant="destructive" onClick={() => actions.onDelete(item)}>
                      <IconTrash />
                      Delete
                    </DropdownMenuItem>
                  )}
                </DropdownMenuGroup>
              </DropdownMenuContent>
            </DropdownMenu>
          </div>
        )
      },
    }),
  ])
}
