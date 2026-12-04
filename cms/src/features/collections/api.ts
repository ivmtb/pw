import { queryOptions } from "@tanstack/react-query"
import { z } from "zod"

import type { Collection } from "@/lib/cms"
import { pw } from "@/lib/pw"

/**
 * A collection's items, read with JsonApi: children of the collection page using its item
 * template, with the collection's columns as `fields` and its default sort. List state (page,
 * search, sort) lives in the URL.
 */

export const PAGE_SIZE = 25

export const collectionKeys = {
  all: ["collections"] as const,
  items: (id: number) => ["collections", id, "items"] as const,
}

export const itemSearchSchema = z.object({
  page: z.number().int().min(1).catch(1).default(1),
  q: z.string().catch("").default(""),
  /** JsonApi sort ("-date"); empty = the collection's default */
  sort: z.string().regex(/^-?[a-z_][a-z0-9_]*$/i).or(z.literal("")).catch("").default(""),
})
export type ItemSearch = z.infer<typeof itemSearchSchema>
export const itemSearchDefaults: ItemSearch = { page: 1, q: "", sort: "" }

export const itemsQueryOptions = (collection: Collection, search: ItemSearch) =>
  queryOptions({
    queryKey: [...collectionKeys.items(collection.id), search],
    queryFn: () =>
      pw.findPages(
        {
          parent: collection.id,
          template: collection.itemTemplate ?? undefined,
          status: "all",
          q: search.q || undefined,
          sort: search.sort || collection.sort || "sort",
          fields: collection.columns.filter((c) => c !== "title").join(",") || undefined,
          start: (search.page - 1) * PAGE_SIZE,
          limit: PAGE_SIZE,
        },
        pw.listSchema
      ),
  })

const collectionPageSchema = z.object({
  id: z.number(),
  access: z.object({ addChildren: z.boolean(), edit: z.boolean() }).loose(),
}).loose()

/** The collection page itself (for "may add items") */
export const collectionPageQueryOptions = (id: number) =>
  queryOptions({ queryKey: ["collections", id, "page"], queryFn: () => pw.getPage(id, collectionPageSchema) })
