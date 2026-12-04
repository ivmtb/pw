import { queryOptions, useQueries } from "@tanstack/react-query"
import { z } from "zod"

import { pageNameSchema, pw, templateSchemaQueryOptions } from "@/lib/pw"

/**
 * The website's page tree: pages under its "pages" container, read with JsonApi children
 * lists. URLs follow Core's Cms module: relative to the container, the child named "home" is "/".
 */

export const pagesKeys = {
  all: ["pages"] as const,
  root: (id: number) => ["pages", "root", id] as const,
}

const rootSchema = z.object({ id: z.number(), path: z.string() }).loose()

/** The "pages" container (for its path) */
export const pagesRootQueryOptions = (id: number) =>
  queryOptions({ queryKey: pagesKeys.root(id), queryFn: () => pw.getPage(id, rootSchema), staleTime: 5 * 60 * 1000 })

/** Whether a page is the website's home page ("/"): named "home", directly under "pages" (Cms::isHome) */
export const isHomePage = (page: { name: string; parentId: number }, root: { id: number }) =>
  page.parentId === root.id && page.name === "home"

/** A page's URL on the website, like Cms::pageUrl() */
export function websiteUrl(page: { path: string; name: string; parentId: number }, root: { id: number; path: string }) {
  if (page.parentId === root.id && page.name === "home") return "/"
  return page.path.startsWith(root.path) ? "/" + page.path.slice(root.path.length) : page.path
}

/** Labels of templates ("Basic page"), loaded from their schemas */
export function useTemplateLabels(names: string[]): Record<string, string> {
  const results = useQueries({ queries: names.map((name) => templateSchemaQueryOptions(name)) })
  return Object.fromEntries(names.map((name, i) => [name, results[i].data?.label || name]))
}

export const newPageSearchSchema = z.object({
  /** Parent page id; default: the website's "pages" container */
  parent: z.number().int().positive().optional().catch(undefined),
  template: z.string().optional().catch(undefined),
})

// ─── Page settings (name, parent, template, status) ─────────────────────────

export const pageSettingsSchema = z.object({
  /** Only in Quick edit; the edit screen changes the title in the form */
  title: z.string().trim().min(1, "Enter a title").max(255, "Use at most 255 characters"),
  name: pageNameSchema,
  /** Parent page id (as a string, for the select) */
  parent: z.string().min(1, "Choose where the page goes"),
  template: z.string().min(1),
  published: z.boolean(),
  hidden: z.boolean(),
})
export type PageSettings = z.infer<typeof pageSettingsSchema>

type SettingsPage = { id: number; title: string; name: string; parentId: number; template: string; published: boolean; hidden: boolean }

export const toSettings = (page: SettingsPage): PageSettings => ({
  title: page.title,
  name: page.name,
  parent: String(page.parentId),
  template: page.template,
  published: page.published,
  hidden: page.hidden,
})

/** Save the settings that changed (JsonApi PATCH: title, name, parent, template, published, hidden) */
export function savePageSettings(page: SettingsPage, values: PageSettings) {
  const body: Parameters<typeof pw.updatePage>[1] = {}
  if (values.title !== page.title) body.title = values.title
  if (values.name !== page.name) body.name = values.name
  if (Number(values.parent) !== page.parentId) body.parent = Number(values.parent)
  if (values.template !== page.template) body.template = values.template
  if (values.published !== page.published) body.published = values.published
  if (values.hidden !== page.hidden) body.hidden = values.hidden
  return Object.keys(body).length ? pw.updatePage(page.id, body, z.unknown()) : Promise.resolve(null)
}

/**
 * Where a page can go: the website's top level and every page the user may add pages to,
 * indented by depth, without the page itself and the pages under it.
 */
export function parentOptions(
  pages: { id: number; parentId: number; sort: number; title: string; access: { addChildren: boolean } }[],
  root: { id: number },
  page: { id: number; parentId: number } | null
) {
  const children = new Map<number, typeof pages>()
  for (const p of pages) children.set(p.parentId, [...(children.get(p.parentId) ?? []), p])
  for (const list of children.values()) list.sort((a, b) => a.sort - b.sort)
  const options = [{ value: String(root.id), label: "Top level" }]
  const walk = (parent: number, depth: number) => {
    for (const p of children.get(parent) ?? []) {
      if (page && p.id === page.id) continue // not into itself or below it
      if (p.access.addChildren || p.id === page?.parentId) options.push({ value: String(p.id), label: `${"— ".repeat(depth + 1)}${p.title}` })
      walk(p.id, depth + 1)
    }
  }
  walk(root.id, 0)
  return options
}
