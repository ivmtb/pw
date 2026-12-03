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
import { formatDateTime } from "@/lib/format"
import { activityKeys, deleteEntry, type ActivityEntry } from "./api"

/** Confirm, then delete an activity entry permanently (superusers only, Core enforces it). */
export function DeleteEntryDialog({
  pageId,
  entry,
  onOpenChange,
}: {
  pageId: number
  entry: ActivityEntry | null
  onOpenChange: (open: boolean) => void
}) {
  const queryClient = useQueryClient()

  const mutation = useMutation({
    mutationFn: (entryId: number) => deleteEntry(pageId, entryId),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: activityKeys.page(pageId) })
      toast.add({ title: "Entry deleted", type: "success" })
      onOpenChange(false)
    },
    onError: (error) =>
      toast.add({
        title: "Couldn't delete the entry",
        description: error instanceof ApiError ? error.message : "Check your connection and try again.",
        type: "error",
      }),
  })

  return (
    <AlertDialog open={!!entry} onOpenChange={onOpenChange}>
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Delete this entry?</AlertDialogTitle>
          <AlertDialogDescription>
            {entry && `${entry.createdUser.name}, ${formatDateTime(entry.created)}. `}
            The entry is deleted permanently and can't be restored.
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>Cancel</AlertDialogCancel>
          <AlertDialogAction
            variant="destructive"
            disabled={mutation.isPending}
            onClick={() => entry && mutation.mutate(entry.id)}
          >
            {mutation.isPending && <Spinner data-icon="inline-start" />}
            Delete entry
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  )
}
