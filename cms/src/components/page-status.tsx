import { useMutation, useQueryClient, type QueryKey } from "@tanstack/react-query"
import { z } from "zod"

import { Field, FieldContent, FieldDescription, FieldLabel } from "@/components/ui/field"
import { Switch } from "@/components/ui/switch"
import { toast } from "@/components/ui/toast"
import { ApiError } from "@/lib/api"
import { pw, pwKeys, type PageAccess } from "@/lib/pw"

/**
 * Published and Hidden switches for a page, saved right away (JsonApi PATCH). Published needs
 * publish access; hidden pages stay public but out of lists and menus.
 */
export function PageStatus({
  page,
  invalidates = [],
  layout = "inline",
  lockPublished,
}: {
  page: { id: number; published: boolean; hidden: boolean; access: PageAccess }
  invalidates?: QueryKey[]
  /** inline: side by side; stacked: one per line (sidebar) */
  layout?: "inline" | "stacked"
  /** Keep a published page published in the CMS (e.g. the home page): the reason shown */
  lockPublished?: string
}) {
  const queryClient = useQueryClient()
  const stacked = layout === "stacked"
  const locked = !!lockPublished && page.published
  const update = useMutation({
    mutationFn: (body: { published?: boolean; hidden?: boolean }) => pw.updatePage(page.id, body, z.unknown()),
    onSuccess: async (_, body) => {
      await Promise.all([pwKeys.all, ...invalidates].map((queryKey) => queryClient.invalidateQueries({ queryKey })))
      toast.add({
        title: body.published !== undefined ? (body.published ? "Published" : "Unpublished") : body.hidden ? "Hidden" : "Shown in lists",
        type: "success",
      })
    },
    onError: (error) =>
      toast.add({ title: "Couldn't change the status", description: error instanceof ApiError ? error.message : "Try again.", type: "error" }),
  })

  return (
    <div className={stacked ? "flex flex-col gap-4" : "flex flex-wrap items-center gap-4"}>
      <Field orientation="horizontal" className={stacked ? undefined : "w-auto"} data-disabled={!page.access.publish || undefined}>
        <Switch
          id={`published-${page.id}`}
          checked={page.published}
          disabled={!page.access.publish || locked || update.isPending}
          onCheckedChange={(published) => update.mutate({ published })}
        />
        <FieldContent>
          <FieldLabel htmlFor={`published-${page.id}`}>Published</FieldLabel>
          {stacked && (
            <FieldDescription>
              {locked
                ? lockPublished
                : page.published
                  ? "Visible on the website."
                  : "A draft: only editors see it."}
            </FieldDescription>
          )}
        </FieldContent>
      </Field>
      <Field orientation="horizontal" className={stacked ? undefined : "w-auto"} data-disabled={!page.access.edit || undefined}>
        <Switch
          id={`hidden-${page.id}`}
          checked={page.hidden}
          disabled={!page.access.edit || update.isPending}
          onCheckedChange={(hidden) => update.mutate({ hidden })}
        />
        <FieldContent>
          <FieldLabel htmlFor={`hidden-${page.id}`}>Hidden</FieldLabel>
          {stacked && <FieldDescription>Online, but left out of menus and lists.</FieldDescription>}
        </FieldContent>
      </Field>
    </div>
  )
}
