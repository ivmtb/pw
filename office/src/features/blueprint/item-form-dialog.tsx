import { useEffect } from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useForm } from "react-hook-form"

import { FormDialog, FormInput, FormSwitch, FormTextarea, useFormMutation } from "@/components/custom-form"
import { itemFormSchema, itemKeys, updateItem, type Item, type ItemFormValues } from "./api"

const toFormValues = (item: Item | null): ItemFormValues => ({
  title: item?.title ?? "",
  summary: item?.fields.blueprint_summary ?? "",
  published: item?.published ?? true,
})

/**
 * Quick edit (a custom form, built from components/custom-form): title, summary and status in
 * a dialog, without leaving the list. The full form, matching the admin, is the item page
 * (routes/_app/items/$id.tsx, <PageForm>).
 */
export function ItemFormDialog({
  item,
  onOpenChange,
}: {
  /** The item to edit; null closes the dialog */
  item: Item | null
  onOpenChange: (open: boolean) => void
}) {
  const canPublish = item?.access.publish ?? false

  const form = useForm<ItemFormValues>({
    resolver: zodResolver(itemFormSchema),
    defaultValues: toFormValues(item),
  })

  useEffect(() => {
    if (item) form.reset(toFormValues(item))
  }, [item, form])

  const save = useFormMutation({
    form,
    // `published` only when the user may change it; JsonApi keeps the current state otherwise
    mutationFn: (values: ItemFormValues) =>
      updateItem(item!.id, { ...values, published: canPublish ? values.published : undefined }),
    fieldMap: { blueprint_summary: "summary" },
    invalidates: [itemKeys.all],
    successMessage: "Item saved",
    errorMessage: "Couldn't save the item",
    onSuccess: () => onOpenChange(false),
  })

  return (
    <FormDialog
      open={!!item}
      onOpenChange={onOpenChange}
      title="Quick edit"
      description="Change the title, summary or status. Open the item for every field."
      submitLabel="Save item"
      pending={save.isPending}
      onSubmit={form.handleSubmit((values) => save.mutate(values))}
    >
      <FormInput control={form.control} name="title" label="Title" required autoFocus />
      <FormTextarea control={form.control} name="summary" label="Summary" description="A sentence or two. Shown in lists." />
      <FormSwitch
        control={form.control}
        name="published"
        label="Published"
        disabled={!canPublish}
        description={canPublish ? "Drafts are visible to editors only." : "You can't change the status of items."}
      />
    </FormDialog>
  )
}
