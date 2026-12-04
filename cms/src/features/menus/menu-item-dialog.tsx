import { useQuery } from "@tanstack/react-query"

import { PageEditor } from "@/components/page-editor"
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog"
import { Skeleton } from "@/components/ui/skeleton"
import { MENU_ITEM_TEMPLATE } from "@/lib/cms"
import { pageWithSchemaQueryOptions, pwKeys, templateSchemaQueryOptions } from "@/lib/pw"

export type MenuItemTarget = { edit: number } | { parent: number; parentTitle: string }

/** Add or edit a menu item in a dialog, with the page editor (the item template's fields). */
export function MenuItemDialog({
  target,
  languages,
  onClose,
}: {
  target: MenuItemTarget | null
  languages: string[]
  onClose: () => void
}) {
  const editId = target && "edit" in target ? target.edit : null
  const page = useQuery({ ...pageWithSchemaQueryOptions(editId ?? 0), enabled: editId !== null })
  const template = useQuery({ ...templateSchemaQueryOptions(MENU_ITEM_TEMPLATE), enabled: !!target && editId === null })
  const common = { languages, title: "Menu item", variant: "plain" as const, onCancel: onClose, onSaved: onClose, invalidates: [pwKeys.all] }

  return (
    <Dialog open={!!target} onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-xl">
        <DialogHeader>
          <DialogTitle>{editId !== null ? "Edit menu item" : "Add menu item"}</DialogTitle>
          <DialogDescription>
            {target && "parent" in target ? `In ${target.parentTitle}.` : "Link to a page of this website or to another address."}
          </DialogDescription>
        </DialogHeader>
        {editId !== null ? (
          page.data ? <PageEditor page={page.data} {...common} /> : <Skeleton className="h-64 w-full" />
        ) : target && "parent" in target ? (
          template.data ? (
            <PageEditor create={{ template: template.data, parent: target.parent }} {...common} />
          ) : (
            <Skeleton className="h-64 w-full" />
          )
        ) : null}
      </DialogContent>
    </Dialog>
  )
}
