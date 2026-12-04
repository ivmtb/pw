import { useMutation, useQueryClient, type QueryKey } from "@tanstack/react-query"

import { toast } from "@/components/ui/toast"
import { ApiError } from "@/lib/api"
import { pw } from "@/lib/pw"

/**
 * Save a sortable-tree move: show the new order at once (query cache), then
 * `PATCH { parent?, position }`; on failure reload the tree from Core.
 */
export function useTreeMove<T extends { id: number; parentId: number }>(queryKey: QueryKey) {
  const queryClient = useQueryClient()
  const mutation = useMutation({
    mutationFn: ({ item, parentId, position }: { item: T; parentId: number; position: number }) =>
      pw.movePage(item.id, parentId === item.parentId ? { position } : { parent: parentId, position }),
    onError: (error) =>
      toast.add({
        title: "Couldn't move it there",
        description: error instanceof ApiError ? error.message : "Check your connection and try again.",
        type: "error",
      }),
    onSettled: () => queryClient.invalidateQueries({ queryKey }),
  })
  return (item: T, parentId: number, position: number, next: T[]) => {
    queryClient.setQueryData(queryKey, next)
    mutation.mutate({ item, parentId, position })
  }
}
