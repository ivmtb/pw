import { useMemo, useState } from "react"
import { useQuery } from "@tanstack/react-query"
import { Link } from "@tanstack/react-router"
import { IconDots, IconFile, IconHome, IconPencilBolt, IconTrash } from "@tabler/icons-react"

import { DeletePageDialog } from "@/components/delete-page-dialog"
import { SortableTree } from "@/components/sortable-tree"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from "@/components/ui/dropdown-menu"
import { Skeleton } from "@/components/ui/skeleton"
import type { Website } from "@/lib/cms"
import { descendantsQueryOptions, type PageListItem } from "@/lib/pw"
import { isHomePage, websiteUrl } from "./api"
import { QuickEditDialog } from "./quick-edit-dialog"

const noMove = () => {}

/**
 * The website's pages as a tree under its "pages" container, always expanded (no drag and
 * drop: pages move with Quick edit → Parent). The home page (house icon) is always first. Titles open the editor; the row menu has Quick
 * edit (name, parent, template, status) and Delete, following each page's access from Core.
 */
export function PageTree({
  website,
  root,
  labels,
}: {
  website: Website
  root: { id: number; path: string }
  labels: Record<string, string>
}) {
  const [deleting, setDeleting] = useState<PageListItem | null>(null)
  const [editing, setEditing] = useState<PageListItem | null>(null)
  const { data, isPending, isError } = useQuery(descendantsQueryOptions(root.id))
  const site = website.name
  // The home page always comes first
  const items = useMemo(() => (data ?? []).map((page) => (isHomePage(page, root) ? { ...page, sort: -1 } : page)), [data, root])

  if (isPending) return <Skeleton className="h-48 w-full" />
  if (isError) return <p className="text-sm text-destructive">Couldn't load the pages. Reload to try again.</p>

  return (
    <>
      <SortableTree
        items={items}
        rootId={root.id}
        label="Pages"
        canNest={() => false}
        canSort={false}
        onMove={noMove}
        empty={<p className="rounded-lg border p-6 text-sm text-muted-foreground">No pages yet.</p>}
        renderRow={(page) => {
          const url = websiteUrl(page, root)
          return (
            <div className="flex min-h-11 items-center gap-2 px-3 py-1.5 hover:bg-muted/50">
              {url === "/" ? <IconHome className="size-4 shrink-0 text-muted-foreground" /> : <IconFile className="size-4 shrink-0 text-muted-foreground" />}
              <Link to="/$site/pages/$id" params={{ site, id: page.id }} className="min-w-0 truncate font-medium underline-offset-4 hover:underline">
                {page.title}
              </Link>
              <span className="hidden truncate text-xs text-muted-foreground sm:inline">{url}</span>
              <div className="ml-auto flex shrink-0 items-center gap-2">
                {!page.published && <Badge variant="outline">Unpublished</Badge>}
                {page.hidden && <Badge variant="secondary">Hidden</Badge>}
                <span className="hidden text-xs text-muted-foreground md:inline">{labels[page.template] ?? page.template}</span>
                {(page.access.edit || (page.access.delete && !isHomePage(page, root))) && (
                  <DropdownMenu>
                    <DropdownMenuTrigger render={<Button variant="ghost" size="icon-sm" aria-label={`Actions for ${page.title}`} />}>
                      <IconDots />
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" className="w-auto min-w-44">
                      {page.access.edit && (
                        <DropdownMenuItem onClick={() => setEditing(page)}>
                          <IconPencilBolt />
                          Quick edit
                        </DropdownMenuItem>
                      )}
                      {page.access.delete && !isHomePage(page, root) && (
                        <>
                          {page.access.edit && <DropdownMenuSeparator />}
                          <DropdownMenuItem variant="destructive" onClick={() => setDeleting(page)}>
                            <IconTrash />
                            Delete
                          </DropdownMenuItem>
                        </>
                      )}
                    </DropdownMenuContent>
                  </DropdownMenu>
                )}
              </div>
            </div>
          )
        }}
      />
      <QuickEditDialog website={website} root={root} page={editing} onClose={() => setEditing(null)} />
      <DeletePageDialog page={deleting} noun="page" onOpenChange={(open) => !open && setDeleting(null)} />
    </>
  )
}
