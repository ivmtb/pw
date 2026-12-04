import { useState } from "react"
import { useQuery } from "@tanstack/react-query"
import { IconDots, IconExternalLink, IconMenu2, IconPencil, IconPlus, IconTrash } from "@tabler/icons-react"

import { DeletePageDialog } from "@/components/delete-page-dialog"
import { MoveMenu } from "@/components/move-menu"
import { SortableTree } from "@/components/sortable-tree"
import { useTreeMove } from "@/components/tree-move"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu"
import { Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyTitle } from "@/components/ui/empty"
import { Skeleton } from "@/components/ui/skeleton"
import { descendantsQueryOptions, type PageListItem } from "@/lib/pw"
import { linkLabel, linkType, MENU_ITEM_FIELDS } from "./api"
import { MenuItemDialog, type MenuItemTarget } from "./menu-item-dialog"

/**
 * A menu's items as a tree (submenus indented). Drag an item by its handle to reorder it or
 * put it into another item (a submenu), or use Move in its menu. Items are added and edited
 * in a dialog with the item template's fields.
 */
export function MenuTree({
  menu,
  languages,
  canAdd,
}: {
  menu: { id: number; title: string }
  languages: string[]
  canAdd: boolean
}) {
  const [dialog, setDialog] = useState<MenuItemTarget | null>(null)
  const [deleting, setDeleting] = useState<PageListItem | null>(null)
  const options = descendantsQueryOptions(menu.id, { fields: MENU_ITEM_FIELDS })
  const { data, isPending } = useQuery(options)
  const move = useTreeMove<PageListItem>(options.queryKey)
  const addTop = () => setDialog({ parent: menu.id, parentTitle: menu.title })

  if (isPending) return <Skeleton className="h-48 w-full" />

  return (
    <>
      <SortableTree
        items={data ?? []}
        rootId={menu.id}
        label={menu.title}
        canNest={(item) => item.access.addChildren}
        canSort={(data ?? []).some((item) => item.access.move)}
        onMove={move}
        empty={
          <Empty className="border">
            <EmptyHeader>
              <EmptyTitle>This menu is empty</EmptyTitle>
              <EmptyDescription>Add items that link to pages of this website or to other addresses.</EmptyDescription>
            </EmptyHeader>
            {canAdd && (
              <EmptyContent>
                <Button onClick={addTop}>
                  <IconPlus data-icon="inline-start" />
                  Add menu item
                </Button>
              </EmptyContent>
            )}
          </Empty>
        }
        renderRow={(item, { handle, move: actions }) => {
          const target = linkLabel(item.fields)
          const external = linkType(item.fields) === "url"
          return (
            <div className="flex min-h-11 items-center gap-2 px-2 py-1.5 hover:bg-muted/50">
              {handle}
              <IconMenu2 className="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
              <button
                type="button"
                className="min-w-0 truncate text-left font-medium underline-offset-4 hover:underline"
                onClick={() => setDialog({ edit: item.id })}
              >
                {item.title}
              </button>
              {target ? (
                <span className="hidden min-w-0 items-center gap-1 truncate text-xs text-muted-foreground sm:flex">
                  → {target}
                  {item.fields?.new_tab === true && <IconExternalLink className="size-3" aria-label="Opens in a new tab" />}
                </span>
              ) : (
                <span className="text-xs text-destructive">No link</span>
              )}
              <div className="ml-auto flex shrink-0 items-center gap-2">
                {!item.published && <Badge variant="outline">Unpublished</Badge>}
                {external && <Badge variant="secondary">External</Badge>}
                <DropdownMenu>
                  <DropdownMenuTrigger render={<Button variant="ghost" size="icon-sm" aria-label={`Actions for ${item.title}`} />}>
                    <IconDots />
                  </DropdownMenuTrigger>
                  <DropdownMenuContent align="end" className="w-auto min-w-52">
                    <DropdownMenuItem onClick={() => setDialog({ edit: item.id })}>
                      <IconPencil />
                      Edit
                    </DropdownMenuItem>
                    {item.access.addChildren && (
                      <DropdownMenuItem onClick={() => setDialog({ parent: item.id, parentTitle: item.title })}>
                        <IconPlus />
                        Add submenu item
                      </DropdownMenuItem>
                    )}
                    <MoveMenu move={actions} intoLabel="Into the item above" outLabel="Out of its submenu" />
                    {item.access.delete && (
                      <>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem variant="destructive" onClick={() => setDeleting(item)}>
                          <IconTrash />
                          Delete
                        </DropdownMenuItem>
                      </>
                    )}
                  </DropdownMenuContent>
                </DropdownMenu>
              </div>
            </div>
          )
        }}
      />
      {canAdd && !!data?.length && (
        <Button variant="outline" className="self-start" onClick={addTop}>
          <IconPlus data-icon="inline-start" />
          Add menu item
        </Button>
      )}
      <MenuItemDialog target={dialog} languages={languages} onClose={() => setDialog(null)} />
      <DeletePageDialog page={deleting} noun="menu item" onOpenChange={(open) => !open && setDeleting(null)} />
    </>
  )
}
