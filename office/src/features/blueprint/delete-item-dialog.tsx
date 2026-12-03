import { useMutation, useQueryClient } from "@tanstack/react-query"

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
import { itemKeys, trashItem, type Item } from "./api"

/** Confirm, then move the item to the ProcessWire trash (it can be restored there). */
export function DeleteItemDialog({ item, onOpenChange }: { item: Item | null; onOpenChange: (open: boolean) => void }) {
  const queryClient = useQueryClient()

  const mutation = useMutation({
    mutationFn: (id: number) => trashItem(id),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: itemKeys.all })
      toast.add({ title: "Item deleted", type: "success" })
      onOpenChange(false)
    },
    onError: (error) =>
      toast.add({
        title: "Couldn't delete the item",
        description: error instanceof ApiError ? error.message : "Check your connection and try again.",
        type: "error",
      }),
  })

  return (
    <AlertDialog open={!!item} onOpenChange={onOpenChange}>
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Delete “{item?.title || "Untitled"}”?</AlertDialogTitle>
          <AlertDialogDescription>
            The item moves to the trash in the System panel, where an administrator can restore it.
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>Cancel</AlertDialogCancel>
          <AlertDialogAction
            variant="destructive"
            disabled={mutation.isPending}
            onClick={() => item && mutation.mutate(item.id)}
          >
            {mutation.isPending && <Spinner data-icon="inline-start" />}
            Delete item
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  )
}
