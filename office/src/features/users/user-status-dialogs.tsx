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
import { deleteUser, setUserActive, userDisplayName, userKeys, type User } from "./api"

const errorDescription = (error: Error) =>
  error instanceof ApiError ? (Object.values(error.errors)[0] ?? error.message) : "Check your connection and try again."

/** Confirm, then deactivate (can't log in, sessions and API keys stop) or activate a user. */
export function ToggleActiveDialog({ user, onOpenChange }: { user: User | null; onOpenChange: (open: boolean) => void }) {
  const queryClient = useQueryClient()
  const activate = !user?.active

  const mutation = useMutation({
    mutationFn: (target: User) => setUserActive(target.id, !target.active),
    onSuccess: async (saved) => {
      await queryClient.invalidateQueries({ queryKey: userKeys.all })
      toast.add({ title: saved.active ? "User activated" : "User deactivated", type: "success" })
      onOpenChange(false)
    },
    onError: (error) =>
      toast.add({
        title: activate ? "Couldn't activate the user" : "Couldn't deactivate the user",
        description: errorDescription(error),
        type: "error",
      }),
  })

  return (
    <AlertDialog open={!!user} onOpenChange={onOpenChange}>
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>
            {activate ? "Activate" : "Deactivate"} {user ? userDisplayName(user) : ""}?
          </AlertDialogTitle>
          <AlertDialogDescription>
            {activate
              ? "They can log in again with their email or user name and password."
              : "They can't log in anymore, and are logged out of every app. Their records and history stay. You can activate them again later."}
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>Cancel</AlertDialogCancel>
          <AlertDialogAction
            variant={activate ? "default" : "destructive"}
            disabled={mutation.isPending}
            onClick={() => user && mutation.mutate(user)}
          >
            {mutation.isPending && <Spinner data-icon="inline-start" />}
            {activate ? "Activate user" : "Deactivate user"}
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  )
}

/** Confirm, then delete a user for good (users have no trash). Suggests deactivating instead. */
export function DeleteUserDialog({
  user,
  onOpenChange,
  onDeleted,
}: {
  user: User | null
  onOpenChange: (open: boolean) => void
  /** After the delete, e.g. leave the user's screen */
  onDeleted?: () => void | Promise<void>
}) {
  const queryClient = useQueryClient()

  const mutation = useMutation({
    mutationFn: (id: number) => deleteUser(id),
    onSuccess: async (_, id) => {
      toast.add({ title: "User deleted", type: "success" })
      onOpenChange(false)
      // Leave the user's screen first, then drop their query (refetching it would be a 404)
      await onDeleted?.()
      queryClient.removeQueries({ queryKey: userKeys.detail(id) })
      await queryClient.invalidateQueries({ queryKey: userKeys.all })
    },
    onError: (error) =>
      toast.add({ title: "Couldn't delete the user", description: errorDescription(error), type: "error" }),
  })

  return (
    <AlertDialog open={!!user} onOpenChange={onOpenChange}>
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Delete {user ? userDisplayName(user) : ""}?</AlertDialogTitle>
          <AlertDialogDescription>
            The account is deleted for good and can't be restored. Records they created stay, without their name. To
            keep their history, deactivate them instead.
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>Cancel</AlertDialogCancel>
          <AlertDialogAction
            variant="destructive"
            disabled={mutation.isPending}
            onClick={() => user && mutation.mutate(user.id)}
          >
            {mutation.isPending && <Spinner data-icon="inline-start" />}
            Delete user
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  )
}
