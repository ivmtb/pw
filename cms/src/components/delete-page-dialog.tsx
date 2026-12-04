import { useMutation, useQueryClient, type QueryKey } from "@tanstack/react-query"

import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from "@/components/ui/alert-dialog"
import { Spinner } from "@/components/ui/spinner"
import { toast } from "@/components/ui/toast"
import { ApiError } from "@/lib/api"
import { pw, pwKeys } from "@/lib/pw"

/**
 * Confirm, then move a page to the trash (JsonApi DELETE). Used for pages, collection items
 * and menu items. `noun` names the thing in the copy ("page", "product", "menu item").
 */
export function DeletePageDialog({
  page,
  noun,
  onOpenChange,
  onDeleted,
  invalidates = [],
}: {
  page: { id: number; title: string; numChildren?: number } | null
  noun: string
  onOpenChange: (open: boolean) => void
  onDeleted?: () => void
  invalidates?: QueryKey[]
}) {
  const queryClient = useQueryClient()
  const remove = useMutation({
    mutationFn: (id: number) => pw.trashPage(id),
    onSuccess: async () => {
      await Promise.all([pwKeys.all, ...invalidates].map((queryKey) => queryClient.invalidateQueries({ queryKey })))
      toast.add({ title: `${page?.title ?? "Page"} deleted` })
      onOpenChange(false)
      onDeleted?.()
    },
    onError: (error) =>
      toast.add({
        title: `Couldn't delete the ${noun}`,
        description: error instanceof ApiError ? error.message : "Try again.",
        type: "error",
      }),
  })

  return (
    <AlertDialog open={!!page} onOpenChange={onOpenChange}>
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Delete {page?.title}?</AlertDialogTitle>
          <AlertDialogDescription>
            The {noun} moves to the trash{page?.numChildren ? `, with the ${page.numChildren} page(s) under it` : ""}. A
            superuser can restore it in the System panel.
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel disabled={remove.isPending}>Cancel</AlertDialogCancel>
          <AlertDialogAction variant="destructive" disabled={remove.isPending} onClick={() => page && remove.mutate(page.id)}>
            {remove.isPending && <Spinner data-icon="inline-start" />}
            Delete {noun}
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  )
}
