import { queryOptions } from "@tanstack/react-query"
import { z } from "zod"

import { pageListSchema, pageSchema, pw } from "@/lib/pw"
import dashboardStatsJson from "./dashboard-stats.json"

/**
 * Blueprint items (demo feature): pages of template `blueprint_item` under the
 * `blueprint_items` container, managed through JsonApi. Copy this folder for a new feature.
 *
 * Two kinds of form, on purpose:
 * - Full page (routes/_app/items/new.tsx, $id.tsx): <PageForm>, the same form as the admin.
 * - Quick edit dialog (item-form-dialog.tsx): a custom form built from components/custom-form.
 * Core side: site/modules/Blueprint/.
 */

export const ITEM_TEMPLATE = "blueprint_item"
const CONTAINER_TEMPLATE = "blueprint_items"

export const itemSchema = pageSchema(
  z.object({
    summary: z.string().nullable().optional(),
  })
)
export type Item = z.infer<typeof itemSchema>

const itemListSchema = pageListSchema(itemSchema)
const countSchema = z.object({ total: z.number() })

/** Form values, validated before they are sent. Core validates again (422 per field). */
export const itemFormSchema = z.object({
  title: z.string().trim().min(1, "Enter a title").max(255, "Use at most 255 characters"),
  summary: z.string().trim().max(2000, "Use at most 2000 characters"),
  published: z.boolean(),
})
export type ItemFormValues = z.infer<typeof itemFormSchema>

/** List state lives in the URL (see routes/_app/items.tsx). */
export const itemSearchSchema = z.object({
  page: z.number().int().min(1).default(1).catch(1),
  q: z.string().default("").catch(""),
  sort: z.enum(["title", "-title", "created", "-created", "modified", "-modified"]).default("-created").catch("-created"),
})
export type ItemSearch = z.infer<typeof itemSearchSchema>
export const itemSearchDefaults: ItemSearch = { page: 1, q: "", sort: "-created" }

export const PAGE_SIZE = 20

export const itemKeys = {
  all: ["blueprint", "items"] as const,
  list: (search: ItemSearch) => [...itemKeys.all, "list", search] as const,
  stats: () => [...itemKeys.all, "stats"] as const,
}

export const itemListQueryOptions = (search: ItemSearch) =>
  queryOptions({
    queryKey: itemKeys.list(search),
    queryFn: () =>
      pw.findPages(
        {
          template: ITEM_TEMPLATE,
          status: "all",
          q: search.q,
          sort: search.sort,
          limit: PAGE_SIZE,
          start: (search.page - 1) * PAGE_SIZE,
          fields: "summary",
        },
        itemListSchema
      ),
  })

/** Dashboard numbers: totals come from JsonApi's `total` with `limit=1`. */
export const itemStatsQueryOptions = () =>
  queryOptions({
    queryKey: itemKeys.stats(),
    queryFn: async () => {
      const weekAgo = new Date(Date.now() - 7 * 24 * 60 * 60 * 1000).toISOString().slice(0, 10)
      const [all, drafts, recent] = await Promise.all([
        pw.findPages({ template: ITEM_TEMPLATE, status: "all", limit: 1 }, countSchema),
        pw.findPages({ template: ITEM_TEMPLATE, status: "unpublished", limit: 1 }, countSchema),
        pw.findPages(
          {
            template: ITEM_TEMPLATE,
            status: "all",
            sort: "-modified",
            limit: 5,
            selector: `modified>=${weekAgo}`,
            fields: "summary",
          },
          itemListSchema
        ),
      ])
      return { total: all.total, drafts: drafts.total, changedThisWeek: recent.total, recent: recent.items }
    },
  })

async function containerId() {
  const result = await pw.findPages({ template: CONTAINER_TEMPLATE, limit: 1 }, pageListSchema(z.object({ id: z.number() })))
  const container = result.items[0]
  if (!container) throw new Error("The Blueprint items container page is missing in Core")
  return container.id
}

/** Parent page of new items (the `blueprint_items` container) */
export const itemContainerQueryOptions = () =>
  queryOptions({ queryKey: [...itemKeys.all, "container"], queryFn: containerId, staleTime: Infinity })

/** `published` is left out when the user may not change it (JsonApi then uses its default). */
type ItemInput = Omit<ItemFormValues, "published"> & { published?: boolean }

const toBody = (values: ItemInput) => ({
  title: values.title,
  published: values.published,
  fields: { summary: values.summary },
})

export function updateItem(id: number, values: ItemInput) {
  return pw.updatePage(id, toBody(values), itemSchema)
}

export function setItemPublished(id: number, published: boolean) {
  return pw.updatePage(id, { published }, itemSchema)
}

export function trashItem(id: number) {
  return pw.trashPage(id)
}

/** Dashboard figures (dashboard-stats.json): which value of itemStatsQueryOptions, with its label */
export const dashboardStats = z
  .array(
    z.object({
      value: z.enum(["total", "drafts", "changedThisWeek"]),
      label: z.string(),
      hint: z.string(),
    })
  )
  .parse(dashboardStatsJson)
