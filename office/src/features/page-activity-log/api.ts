import { infiniteQueryOptions } from "@tanstack/react-query"
import { z } from "zod"

import { api } from "@/lib/api"

/**
 * Activity log of any page (notes and messages), from Core's PageActivityLog module:
 * GET/POST /api/page-activity-log/{id}/. Entries are added on demand and never edited.
 * Core side: site/modules/PageActivityLog/.
 *
 * Other features don't import this folder: a record's route puts <ActivityDrawer pageId />
 * in the top bar with <HeaderActions>.
 */

export const VIEW_PERMISSION = "activity-log-view"
export const ADD_PERMISSION = "activity-log-add"

/** Mirrors the field's maxlength in Core (message, max in the POST endpoint) */
export const MESSAGE_MAX = 5000
const PAGE_SIZE = 20

export const activityEntrySchema = z.object({
  id: z.number(),
  message: z.string(),
  created: z.string(),
  createdUser: z.object({ id: z.number(), name: z.string() }),
})
export type ActivityEntry = z.infer<typeof activityEntrySchema>

const activityListSchema = z.object({
  items: z.array(activityEntrySchema),
  total: z.number(),
  start: z.number(),
  limit: z.number(),
})

export const activityKeys = {
  all: ["page-activity-log"] as const,
  page: (pageId: number) => [...activityKeys.all, pageId] as const,
}

const url = (pageId: number) => `/api/page-activity-log/${pageId}/`

/** Entries newest first, PAGE_SIZE at a time ("Show older" loads the next page). */
export const activityQueryOptions = (pageId: number) =>
  infiniteQueryOptions({
    queryKey: activityKeys.page(pageId),
    queryFn: ({ pageParam }) => api.get(url(pageId), activityListSchema, { limit: PAGE_SIZE, start: pageParam }),
    initialPageParam: 0,
    getNextPageParam: (last) => (last.start + last.items.length < last.total ? last.start + last.items.length : undefined),
  })

export const noteFormSchema = z.object({
  message: z.string().trim().min(1, "Write a note").max(MESSAGE_MAX, `Use at most ${MESSAGE_MAX} characters`),
})
export type NoteFormValues = z.infer<typeof noteFormSchema>

export function addNote(pageId: number, values: NoteFormValues) {
  return api.post(url(pageId), { message: values.message }, activityEntrySchema)
}

/** Deletes an entry permanently. Core allows it to superusers only (403 otherwise). */
export function deleteEntry(pageId: number, entryId: number) {
  return api.delete(`${url(pageId)}${entryId}/`)
}
