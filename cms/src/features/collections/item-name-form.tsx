import { useEffect } from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useQueryClient } from "@tanstack/react-query"
import { useForm } from "react-hook-form"
import { z } from "zod"

import { FormInput, useFormMutation } from "@/components/custom-form"
import { Button } from "@/components/ui/button"
import { FieldGroup } from "@/components/ui/field"
import { Spinner } from "@/components/ui/spinner"
import { pageNameSchema, pw, pwKeys } from "@/lib/pw"
import { collectionKeys } from "./api"

const schema = z.object({ name: pageNameSchema })
type Values = z.infer<typeof schema>

/**
 * An item's name (its URL segment, "slug": what front ends use in
 * /collections/{collection}/{item}/). Saved on its own, like the status switches.
 */
export function ItemNameForm({ item }: { item: { id: number; name: string; title: string; access: { edit: boolean } } }) {
  const queryClient = useQueryClient()
  const form = useForm<Values>({ resolver: zodResolver(schema), defaultValues: { name: item.name } })
  useEffect(() => form.reset({ name: item.name }), [item.name, form])

  const save = useFormMutation({
    form,
    mutationFn: (values: Values) => pw.updatePage(item.id, { name: values.name }, z.unknown()),
    fieldMap: { name: "name" },
    invalidates: [pwKeys.all, collectionKeys.all],
    successMessage: `${item.title} saved`,
    errorMessage: `Couldn't rename ${item.title}`,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: pwKeys.page(item.id) }),
  })

  return (
    <form noValidate onSubmit={form.handleSubmit((values) => save.mutate(values))}>
      <FieldGroup className="gap-4">
        <FormInput
          control={form.control}
          name="name"
          label="Name (slug)"
          required
          disabled={!item.access.edit}
          autoCapitalize="none"
          spellCheck={false}
          description="The item's part of the URL."
        />
        <Button type="submit" variant="outline" disabled={save.isPending || !form.formState.isDirty}>
          {save.isPending && <Spinner data-icon="inline-start" />}
          Save name
        </Button>
      </FieldGroup>
    </form>
  )
}
