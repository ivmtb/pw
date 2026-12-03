import { useMutation, useQueryClient, type QueryKey } from "@tanstack/react-query"
import type { FieldPath, FieldValues, UseFormReturn } from "react-hook-form"

import { toast } from "@/components/ui/toast"
import { ApiError } from "@/lib/api"

/**
 * Saves a hand-built form through Core and handles the outcome the same way everywhere:
 *
 * - success: refreshes `invalidates`, shows `successMessage`, calls `onSuccess`
 * - 422: puts Core's per-field messages on the form fields (`fieldMap` maps Core field names
 *   such as `blueprint_summary` to form field names such as `summary`; same names need no map)
 * - other errors: an error toast with Core's message
 *
 *   const save = useFormMutation({ form, mutationFn: saveItem, successMessage: "Item saved",
 *     errorMessage: "Couldn't save the item", invalidates: [itemKeys.all], onSuccess: close })
 *   <form onSubmit={form.handleSubmit((values) => save.mutate(values))}>
 */
export function useFormMutation<TValues extends FieldValues, TResult>({
  form,
  mutationFn,
  successMessage,
  errorMessage,
  fieldMap = {},
  invalidates = [],
  onSuccess,
}: {
  form: UseFormReturn<TValues>
  mutationFn: (values: TValues) => Promise<TResult>
  successMessage: string
  errorMessage: string
  fieldMap?: Record<string, FieldPath<TValues>>
  invalidates?: QueryKey[]
  onSuccess?: (result: TResult) => void | Promise<void>
}) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn,
    onSuccess: async (result) => {
      await Promise.all(invalidates.map((queryKey) => queryClient.invalidateQueries({ queryKey })))
      toast.add({ title: successMessage, type: "success" })
      await onSuccess?.(result)
    },
    onError: (error) => {
      if (error instanceof ApiError && error.status === 422) {
        const values = form.getValues()
        let shown = false
        for (const [key, message] of Object.entries(error.errors)) {
          const coreName = key.split(".")[0]
          const name = fieldMap[coreName] ?? (coreName in values ? (coreName as FieldPath<TValues>) : null)
          if (!name) continue
          form.setError(name, { message }, { shouldFocus: !shown })
          shown = true
        }
        if (shown) return
      }
      toast.add({
        title: errorMessage,
        description: error instanceof ApiError ? (Object.values(error.errors)[0] ?? error.message) : "Check your connection and try again.",
        type: "error",
      })
    },
  })
}
