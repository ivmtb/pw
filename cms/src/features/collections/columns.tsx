import { Link } from "@tanstack/react-router"
import { IconDots, IconPencil, IconTrash } from "@tabler/icons-react"

import { columnHelper } from "@/components/data-table"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from "@/components/ui/dropdown-menu"
import type { Collection } from "@/lib/cms"
import { formatDate, formatDateTime } from "@/lib/format"
import type { FieldDescriptor, PageListItem } from "@/lib/pw"

type Obj = Record<string, unknown>

/** A JsonApi value as short table text (or a thumbnail for images) */
function CellValue({ value, field }: { value: unknown; field?: FieldDescriptor }) {
  if (value == null || value === "" || (Array.isArray(value) && !value.length)) return <span className="text-muted-foreground">–</span>
  const kind = field?.kind
  if (kind === "image") {
    const first = (Array.isArray(value) ? value[0] : value) as Obj
    return typeof first?.url === "string" ? <img src={first.url} alt="" loading="lazy" className="size-10 rounded object-cover" /> : null
  }
  if (kind === "checkbox" || typeof value === "boolean") return <>{value ? "Yes" : "No"}</>
  if (kind === "datetime" && typeof value === "string") return <span className="tabular-nums">{field?.timeInputFormat ? formatDateTime(value) : formatDate(value)}</span>
  if (Array.isArray(value)) return <>{value.map((v) => text(v)).join(", ")}</>
  return <span className={typeof value === "number" || kind === "decimal" ? "tabular-nums" : undefined}>{text(value)}</span>
}

function text(value: unknown): string {
  if (value == null) return ""
  if (typeof value === "string") return value.replace(/<[^>]+>/g, " ").replace(/\s+/g, " ").trim().slice(0, 120)
  if (typeof value === "object") {
    const o = value as Obj
    if (typeof o.title === "string") return o.title
    if (typeof o.basename === "string") return o.basename
    if ("fields" in o) return ""
    return text(Object.values(o)[0])
  }
  return String(value)
}

/**
 * Table columns from the collection's settings: title (links to the item), the configured
 * columns (labels from the item template), status, last change and actions.
 */
export function itemColumns({
  site,
  collection,
  fields,
  onDelete,
}: {
  site: string
  collection: Collection
  fields: Record<string, FieldDescriptor>
  onDelete: (item: PageListItem) => void
}) {
  const col = columnHelper<PageListItem>()
  return col.columns([
    col.accessor("title", {
      header: fields.title?.label || "Title",
      cell: ({ row }) => (
        <Link
          to="/$site/collections/$collection/$id"
          params={{ site, collection: collection.name, id: row.original.id }}
          className="font-medium underline-offset-4 hover:underline"
        >
          {row.original.title}
        </Link>
      ),
    }),
    ...collection.columns
      .filter((name) => name !== "title")
      .map((name) =>
        col.display({
          id: name,
          header: fields[name]?.label || name,
          enableSorting: !["image", "file", "repeater", "fieldsetPage", "page", "options"].includes(fields[name]?.kind ?? ""),
          cell: ({ row }) => <CellValue value={row.original.fields?.[name]} field={fields[name]} />,
        })
      ),
    col.accessor("published", {
      header: "Status",
      enableSorting: false,
      cell: ({ row }) => (
        <div className="flex gap-1">
          {row.original.published ? <Badge>Published</Badge> : <Badge variant="outline">Unpublished</Badge>}
          {row.original.hidden && <Badge variant="secondary">Hidden</Badge>}
        </div>
      ),
    }),
    col.accessor("modified", {
      header: "Changed",
      cell: ({ getValue }) => <span className="text-muted-foreground tabular-nums">{formatDate(getValue())}</span>,
    }),
    col.display({
      id: "actions",
      header: () => <span className="sr-only">Actions</span>,
      cell: ({ row }) => (
        <div className="flex justify-end">
          <DropdownMenu>
            <DropdownMenuTrigger render={<Button variant="ghost" size="icon-sm" aria-label={`Actions for ${row.original.title}`} />}>
              <IconDots />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
              <DropdownMenuItem
                render={<Link to="/$site/collections/$collection/$id" params={{ site, collection: collection.name, id: row.original.id }} />}
              >
                <IconPencil />
                Edit
              </DropdownMenuItem>
              {row.original.access.delete && (
                <DropdownMenuItem variant="destructive" onClick={() => onDelete(row.original)}>
                  <IconTrash />
                  Delete
                </DropdownMenuItem>
              )}
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      ),
    }),
  ])
}
