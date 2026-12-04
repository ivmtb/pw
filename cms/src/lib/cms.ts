import { queryOptions, useQuery, useSuspenseQuery } from "@tanstack/react-query"
import { useParams } from "@tanstack/react-router"
import { z } from "zod"

import { api } from "@/lib/api"

/**
 * The websites the current user manages, from Core's Cms module
 * (`GET /api/cms/me/websites/`, site/modules/Cms/AGENTS.md). Everything else (pages, items,
 * menu items, settings) is read and written through JsonApi (`lib/pw.ts`).
 */

export const collectionSchema = z.object({
  id: z.number(),
  name: z.string(),
  title: z.string(),
  published: z.boolean(),
  /** Template of the collection's items, null until it is set */
  itemTemplate: z.string().nullable(),
  /** Item fields shown as table columns, in order */
  columns: z.array(z.string()),
  /** Default sort, JsonApi format: "-date", "title", "sort" (manual) */
  sort: z.string(),
})
export type Collection = z.infer<typeof collectionSchema>

export const menuSchema = z.object({ id: z.number(), name: z.string(), title: z.string() })
export type Menu = z.infer<typeof menuSchema>

export const websiteSchema = z.object({
  id: z.number(),
  name: z.string(),
  title: z.string(),
  published: z.boolean(),
  /** Hidden in ProcessWire: only superusers get it */
  hidden: z.boolean(),
  /** admin: also edits the website's settings; editor: pages, items and menus */
  role: z.enum(["admin", "editor"]).nullable(),
  /** Language names the website uses, default first */
  languages: z.array(z.string()),
  /** Templates offered for new pages */
  pageTemplates: z.array(z.string()),
  /** The website's "pages" container */
  pagesId: z.number().nullable(),
  collections: z.array(collectionSchema),
  menus: z.array(menuSchema),
  /** The website's MCP server, for users who may connect AI apps to it (cms-mcp-use) */
  mcpUrl: z.string().nullable().optional(),
})
export type Website = z.infer<typeof websiteSchema>

const websitesSchema = z.object({ items: z.array(websiteSchema) })

export const cmsKeys = {
  all: ["cms"] as const,
  websites: ["cms", "websites"] as const,
}

export const websitesQueryOptions = queryOptions({
  queryKey: cmsKeys.websites,
  queryFn: async () => (await api.get("/api/cms/me/websites/", websitesSchema)).items,
  staleTime: 60 * 1000,
})

/** The template the website's menus use for their items (reserved, Cms module) */
export const MENU_ITEM_TEMPLATE = "website_menu_item"

/** Last website the user worked on, to open it again */
const LAST_SITE_KEY = "cms.lastWebsite"
export const lastWebsite = {
  get: () => localStorage.getItem(LAST_SITE_KEY),
  set: (name: string) => localStorage.setItem(LAST_SITE_KEY, name),
}

/**
 * The website of the current route (`/$site/…`). Only use under `routes/_app/$site/`, whose
 * layout loads the websites and 404s unknown names.
 */
export function useWebsite(): Website {
  const { site } = useParams({ strict: false }) as { site?: string }
  const { data } = useSuspenseQuery(websitesQueryOptions)
  const website = data.find((w) => w.name === site)
  if (!website) throw new Error(`Website "${site}" is not loaded`)
  return website
}

/** The website of the current route, or null outside `/$site/…` */
export function useCurrentWebsite(): Website | null {
  const { site } = useParams({ strict: false }) as { site?: string }
  const { data } = useQuery(websitesQueryOptions)
  return data?.find((w) => w.name === site) ?? null
}
