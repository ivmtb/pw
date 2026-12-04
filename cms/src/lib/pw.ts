import { queryOptions } from "@tanstack/react-query"
import { z } from "zod"

import { api } from "@/lib/api"

/**
 * Helpers for Core's JsonApi (`/api/pw/`): page CRUD for any template, field schemas,
 * uploads and languages. See site/modules/JsonApi/AGENTS.md for query parameters and value
 * formats. The page editor (components/page-editor) reads pages with `?schema=1&translations=1`.
 */

export const pageAccessSchema = z.object({
  edit: z.boolean(),
  publish: z.boolean(),
  delete: z.boolean(),
  move: z.boolean(),
  addChildren: z.boolean(),
})

/** A page as JsonApi returns it, with a typed `fields` object. */
export function pageSchema<F extends z.ZodType>(fields: F) {
  return z.object({
    id: z.number(),
    name: z.string(),
    title: z.string(),
    path: z.string(),
    template: z.string(),
    parentId: z.number(),
    published: z.boolean(),
    hidden: z.boolean(),
    locked: z.boolean(),
    created: z.string(),
    modified: z.string(),
    publishedAt: z.string().nullable().optional(),
    numChildren: z.number(),
    access: pageAccessSchema,
    fields,
  })
}

/** `GET /api/pw/pages/` list response. */
export function pageListSchema<P extends z.ZodType>(page: P) {
  return z.object({
    total: z.number(),
    start: z.number(),
    limit: z.number(),
    count: z.number(),
    items: z.array(page),
  })
}

/** A file in a file field (JsonApi `file` kind). */
export const fileSchema = z.object({
  url: z.string(),
  basename: z.string(),
  /** A string, or `{ default, es… }` with `?translations=1` on a multi-language site */
  description: z.union([z.string(), z.record(z.string(), z.string())]).nullable().optional(),
  ext: z.string(),
  filesize: z.number(),
  modified: z.string().nullable().optional(),
  tags: z.string().nullable().optional(),
  /** Images only */
  width: z.number().optional(),
  height: z.number().optional(),
})
export type PwFile = z.infer<typeof fileSchema>

/**
 * One field of a template, as `GET /api/pw/templates/{name}/` describes it (template context:
 * labels, required, visibility). Per-kind settings (maxlength, options, extensions…) stay in
 * the object; read them with the helpers in components/page-form.
 */
export const fieldDescriptorSchema = z
  .object({
    name: z.string(),
    kind: z.string(),
    label: z.string().nullable().optional(),
    type: z.string(),
    description: z.string().nullable().optional(),
    notes: z.string().nullable().optional(),
    required: z.boolean().nullable().optional(),
    requiredIf: z.string().nullable().optional(),
    showIf: z.string().nullable().optional(),
    columnWidth: z.number().nullable().optional(),
    collapsed: z.number().nullable().optional(),
    /** The field's Visibility setting: open, closed (always or in some state) or hidden */
    visibility: z.enum(["open", "closed", "hidden"]).optional(),
    /** Display-only (locked Visibility options) */
    locked: z.boolean().optional(),
    /** With `?schema=1` on a page: the current user may see / change this field on that page */
    viewable: z.boolean().optional(),
    editable: z.boolean().optional(),
    readonly: z.boolean().nullable().optional(),
    multilanguage: z.boolean().nullable().optional(),
    multiple: z.boolean().nullable().optional(),
    maxlength: z.number().nullable().optional(),
    minlength: z.number().nullable().optional(),
    placeholder: z.string().nullable().optional(),
    pattern: z.string().nullable().optional(),
    min: z.number().nullable().optional(),
    max: z.number().nullable().optional(),
    maxFiles: z.number().nullable().optional(),
    extensions: z.array(z.string()).nullable().optional(),
    maxFilesize: z.number().nullable().optional(),
    options: z.array(z.object({ id: z.number(), value: z.string().nullable().optional(), title: z.string() })).nullable().optional(),
    inputfield: z.string().nullable().optional(),
    precision: z.number().nullable().optional(),
    dateInputFormat: z.string().nullable().optional(),
    timeInputFormat: z.string().nullable().optional(),
    /** Repeaters */
    minItems: z.number().nullable().optional(),
    maxItems: z.number().nullable().optional(),
    maxDepth: z.number().nullable().optional(),
    /** Repeater and FieldsetPage: their sub-fields (a field set) */
    order: z.array(z.string()).optional(),
    get fields() {
      return z.record(z.string(), fieldDescriptorSchema).optional()
    },
  })
  .loose()
export type FieldDescriptor = {
  name: string
  kind: string
  label?: string | null
  type: string
  description?: string | null
  notes?: string | null
  required?: boolean | null
  requiredIf?: string | null
  showIf?: string | null
  columnWidth?: number | null
  collapsed?: number | null
  visibility?: "open" | "closed" | "hidden"
  locked?: boolean
  viewable?: boolean
  editable?: boolean
  readonly?: boolean | null
  multilanguage?: boolean | null
  multiple?: boolean | null
  maxlength?: number | null
  minlength?: number | null
  placeholder?: string | null
  pattern?: string | null
  min?: number | null
  max?: number | null
  maxFiles?: number | null
  extensions?: string[] | null
  maxFilesize?: number | null
  options?: { id: number; value?: string | null; title: string }[] | null
  inputfield?: string | null
  precision?: number | null
  dateInputFormat?: string | null
  timeInputFormat?: string | null
  minItems?: number | null
  maxItems?: number | null
  maxDepth?: number | null
  order?: string[]
  fields?: Record<string, FieldDescriptor>
  [key: string]: unknown
}

/**
 * Field descriptors keyed by name, plus their order (template order, fieldset/tab markers
 * included): `fields.logo.extensions` for lookup, `order` to lay out a form.
 */
export const fieldSetSchema = z.object({
  order: z.array(z.string()),
  fields: z.record(z.string(), fieldDescriptorSchema),
})
export type FieldSet = { order: string[]; fields: Record<string, FieldDescriptor> }

/** Descriptors in order (for forms) */
export const orderedFields = (set: FieldSet): FieldDescriptor[] =>
  set.order.flatMap((name) => (set.fields[name] ? [set.fields[name]] : []))

export const templateSchema = z
  .object({
    name: z.string(),
    label: z.string().nullable().optional(),
    order: z.array(z.string()),
    fields: z.record(z.string(), fieldDescriptorSchema),
    noChildren: z.boolean().optional(),
  })
  .loose()
export type TemplateSchema = {
  name: string
  label?: string | null
  order: string[]
  fields: Record<string, FieldDescriptor>
  noChildren?: boolean
  [key: string]: unknown
}

/** Selectable values of a page reference or options field. */
const optionListSchema = z.object({
  total: z.number(),
  items: z.array(z.object({ id: z.number(), title: z.string().nullable().optional(), value: z.string().optional() })),
})

export const pageWithSchemaSchema = z
  .object({
    id: z.number(),
    name: z.string(),
    title: z.string(),
    path: z.string(),
    template: z.string(),
    parentId: z.number(),
    published: z.boolean(),
    hidden: z.boolean(),
    modified: z.string(),
    access: pageAccessSchema,
    fields: z.record(z.string(), z.unknown()),
    schema: fieldSetSchema,
  })
  .loose()
export type PageAccess = z.infer<typeof pageAccessSchema>
export type UserRef = { id: number; name: string }
const userRefSchema = z.object({ id: z.number(), name: z.string() }).nullable().optional()
export type PageWithSchema = {
  id: number
  name: string
  title: string
  path: string
  template: string
  parentId: number
  published: boolean
  hidden: boolean
  modified: string
  created?: string
  publishedAt?: string | null
  /** Who created / last changed the page (logged-in requests) */
  createdBy?: UserRef | null
  modifiedBy?: UserRef | null
  access: PageAccess
  fields: Record<string, unknown>
  schema: FieldSet
  [key: string]: unknown
}

/** A page in a list (no field values unless asked for with `fields`) */
export const pageListItemSchema = z
  .object({
    id: z.number(),
    name: z.string(),
    title: z.string(),
    path: z.string(),
    template: z.string(),
    parentId: z.number(),
    published: z.boolean(),
    hidden: z.boolean(),
    modified: z.string(),
    created: z.string().optional(),
    createdBy: userRefSchema,
    modifiedBy: userRefSchema,
    sort: z.number(),
    numChildren: z.number(),
    access: pageAccessSchema,
    fields: z.record(z.string(), z.unknown()).optional(),
  })
  .loose()
export type PageListItem = z.infer<typeof pageListItemSchema>
export const pageListResponseSchema = pageListSchema(pageListItemSchema)
export type PageListResponse = z.infer<typeof pageListResponseSchema>

/** A page name (its URL segment, "slug") as ProcessWire allows it */
export const pageNameSchema = z
  .string()
  .trim()
  .min(1, "Enter a name")
  .max(128, "Use at most 128 characters")
  .regex(/^[a-z0-9][a-z0-9._-]*$/, "Use lowercase letters, numbers, - _ and . only")

/** The site's languages (`GET /api/pw/` → languages) */
const indexSchema = z.object({
  languages: z.array(z.object({ name: z.string(), title: z.string(), default: z.boolean() })).optional(),
}).loose()
export type Language = { name: string; title: string; default: boolean }

const uploadSchema = z.object({ field: z.string(), value: z.unknown() })

/** The page a form works on: an existing page, or a new one (template + parent) */
export type PageTarget = { page: number } | { template: string; parent: number }

export type PageQuery = {
  template?: string
  parent?: string | number
  q?: string
  status?: "published" | "unpublished" | "all"
  selector?: string
  ancestor?: string | number
  sort?: string
  limit?: number
  start?: number
  /** Field names to include in each item's `fields`, comma-separated */
  fields?: string
}

export const pw = {
  /** Schema of a page list with any fields (for `findPages` without a typed schema) */
  listSchema: pageListResponseSchema,
  findPages: <S extends z.ZodType>(query: PageQuery, schema: S) => api.get("/api/pw/pages/", schema, query),
  getPage: <S extends z.ZodType>(id: number, schema: S) => api.get(`/api/pw/pages/${id}/`, schema),
  /**
   * Every page under a page (any depth, any status the user may see), loaded in batches of
   * 200: the input of a tree. Order is the page tree's (parent, then sort).
   */
  descendants: async (id: number, query: PageQuery = {}) => {
    const items: PageListItem[] = []
    for (let start = 0; ; start += 200) {
      const page = await api.get("/api/pw/pages/", pageListResponseSchema, { status: "all", ancestor: id, sort: "sort", limit: 200, start, ...query })
      items.push(...page.items)
      if (!page.items.length || items.length >= page.total) return items
    }
  },
  /** Move a page: to a position among its siblings (0 = first), optionally under a new parent */
  movePage: (id: number, move: { parent?: number; position: number }) => api.patch(`/api/pw/pages/${id}/`, move),
  /** Children of a page (any status the user may see) */
  children: (id: number, query: PageQuery = {}) =>
    api.get(`/api/pw/pages/${id}/children/`, pageListResponseSchema, { status: "all", limit: 200, ...query }),
  /**
   * A page with its field values (`fields`) and field descriptors for the current user
   * (`schema`). Multi-language values come as `{ default, es… }` (`translations=1`).
   */
  getPageWithSchema: (id: number) =>
    api.get(`/api/pw/pages/${id}/`, pageWithSchemaSchema, { schema: 1, depth: 0, translations: 1 }) as Promise<PageWithSchema>,
  languages: async (): Promise<Language[]> => (await api.get("/api/pw/", indexSchema)).languages ?? [],
  createPage: <S extends z.ZodType>(
    body: { template: string; parent: string | number; title?: string; published?: boolean; fields?: Record<string, unknown> },
    schema: S
  ) => api.post("/api/pw/pages/", body, schema),
  updatePage: <S extends z.ZodType>(
    id: number,
    body: {
      title?: string
      name?: string
      parent?: number
      template?: string
      published?: boolean
      hidden?: boolean
      fields?: Record<string, unknown>
    },
    schema: S
  ) => api.patch(`/api/pw/pages/${id}/`, body, schema),
  trashPage: (id: number) => api.delete(`/api/pw/pages/${id}/`),
  getTemplate: (name: string) => api.get(`/api/pw/templates/${name}/`, templateSchema) as Promise<TemplateSchema>,
  /** Choices of a page reference or options field, for a page being edited or created */
  fieldOptions: (field: string, target: PageTarget) =>
    api.get(`/api/pw/fields/${field}/options/`, optionListSchema, { ...target, limit: 200 }),
  /**
   * Upload to a file/image field. Single-file fields replace their file. `pageId` may be a
   * repeater item or FieldsetPage id (files inside them).
   */
  uploadFiles: (pageId: number, field: string, files: File[]) => {
    const form = new FormData()
    for (const file of files) form.append(files.length === 1 ? "file" : "files[]", file)
    return api.upload(`/api/pw/pages/${pageId}/files/${field}/`, form, uploadSchema)
  },
  deleteFile: (pageId: number, field: string, basename: string) =>
    api.delete(`/api/pw/pages/${pageId}/files/${field}/${encodeURIComponent(basename)}/`),
}

// ─── Query options shared by features ───────────────────────────────────────

export const pwKeys = {
  all: ["pw"] as const,
  languages: ["pw", "languages"] as const,
  children: (id: number) => ["pw", "children", id] as const,
  page: (id: number) => ["pw", "page", id] as const,
  pageWithSchema: (id: number) => ["pw", "page", id, "schema"] as const,
  template: (name: string) => ["pw", "template", name] as const,
}

/** A page with values and per-user field schema: the input of `<PageEditor page={…}>` */
export const pageWithSchemaQueryOptions = (id: number) =>
  queryOptions({ queryKey: pwKeys.pageWithSchema(id), queryFn: () => pw.getPageWithSchema(id) })

/** A template's field schema: the input of `<PageEditor create={{ template, parent }}>` */
export const templateSchemaQueryOptions = (name: string) =>
  queryOptions({ queryKey: pwKeys.template(name), queryFn: () => pw.getTemplate(name), staleTime: 5 * 60 * 1000 })

/** Every page under a page, for trees (sortable-tree) */
export const descendantsQueryOptions = (id: number, query: PageQuery = {}) =>
  queryOptions({ queryKey: [...pwKeys.children(id), "all", query], queryFn: () => pw.descendants(id, query) })

/** Children of a page, for trees */
export const childrenQueryOptions = (id: number, query: PageQuery = {}) =>
  queryOptions({ queryKey: [...pwKeys.children(id), query], queryFn: () => pw.children(id, query) })

/** The site's languages (names and titles) */
export const languagesQueryOptions = queryOptions({
  queryKey: pwKeys.languages,
  queryFn: pw.languages,
  staleTime: 30 * 60 * 1000,
})
