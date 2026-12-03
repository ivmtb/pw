import { queryOptions } from "@tanstack/react-query"
import { z } from "zod"

import { api } from "@/lib/api"

/**
 * Helpers for Core's JsonApi (`/api/pw/`): plain page CRUD for any template.
 * See site/modules/JsonApi/AGENTS.md for query parameters and value formats.
 * Features define their own `fields` schema and build on these.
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
  description: z.string().nullable().optional(),
  ext: z.string(),
  filesize: z.number(),
  modified: z.string().nullable().optional(),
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
  })
  .loose()
export type FieldDescriptor = z.infer<typeof fieldDescriptorSchema>

/**
 * Field descriptors keyed by name, plus their order (template order, fieldset/tab markers
 * included): `fields.logo.extensions` for lookup, `order` to lay out a form.
 */
export const fieldSetSchema = z.object({
  order: z.array(z.string()),
  fields: z.record(z.string(), fieldDescriptorSchema),
})
export type FieldSet = z.infer<typeof fieldSetSchema>

/** Descriptors in order (for forms) */
export const orderedFields = (set: FieldSet): FieldDescriptor[] =>
  set.order.flatMap((name) => (set.fields[name] ? [set.fields[name]] : []))

export const templateSchema = z
  .object({
    name: z.string(),
    label: z.string().nullable().optional(),
    order: z.array(z.string()),
    fields: z.record(z.string(), fieldDescriptorSchema),
  })
  .loose()
export type TemplateSchema = z.infer<typeof templateSchema>

/** Selectable values of a page reference or options field. */
const optionListSchema = z.object({
  total: z.number(),
  items: z.array(z.object({ id: z.number(), title: z.string().nullable().optional(), value: z.string().optional() })),
})

export const pageWithSchemaSchema = z
  .object({
    id: z.number(),
    title: z.string(),
    template: z.string(),
    access: pageAccessSchema,
    fields: z.record(z.string(), z.unknown()),
    schema: fieldSetSchema,
  })
  .loose()
export type PageWithSchema = z.infer<typeof pageWithSchemaSchema>

const uploadSchema = z.object({ field: z.string(), value: z.unknown() })

/** The page a form works on: an existing page, or a new one (template + parent) */
export type PageTarget = { page: number } | { template: string; parent: number }

export type PageQuery = {
  template?: string
  parent?: string | number
  q?: string
  status?: "published" | "unpublished" | "all"
  selector?: string
  sort?: string
  limit?: number
  start?: number
  /** Field names to include in each item's `fields`, comma-separated */
  fields?: string
}

export const pw = {
  findPages: <S extends z.ZodType>(query: PageQuery, schema: S) => api.get("/api/pw/pages/", schema, query),
  getPage: <S extends z.ZodType>(id: number, schema: S) => api.get(`/api/pw/pages/${id}/`, schema),
  /** A page with its field values (`fields`) and field descriptors for the current user (`schema`) */
  getPageWithSchema: (id: number) => api.get(`/api/pw/pages/${id}/`, pageWithSchemaSchema, { schema: 1, depth: 0 }),
  createPage: <S extends z.ZodType>(
    body: { template: string; parent: string | number; title?: string; published?: boolean; fields?: Record<string, unknown> },
    schema: S
  ) => api.post("/api/pw/pages/", body, schema),
  updatePage: <S extends z.ZodType>(
    id: number,
    body: { title?: string; published?: boolean; hidden?: boolean; fields?: Record<string, unknown> },
    schema: S
  ) => api.patch(`/api/pw/pages/${id}/`, body, schema),
  trashPage: (id: number) => api.delete(`/api/pw/pages/${id}/`),
  getTemplate: (name: string) => api.get(`/api/pw/templates/${name}/`, templateSchema),
  /** Choices of a page reference or options field, for a page being edited or created */
  fieldOptions: (field: string, target: PageTarget) =>
    api.get(`/api/pw/fields/${field}/options/`, optionListSchema, { ...target, limit: 200 }),
  /** Upload to a file/image field. Single-file fields replace their file. */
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
  page: (id: number) => ["pw", "page", id] as const,
  pageWithSchema: (id: number) => ["pw", "page", id, "schema"] as const,
  template: (name: string) => ["pw", "template", name] as const,
}

/** A page with values and per-user field schema: the input of `<PageForm page={…}>` */
export const pageWithSchemaQueryOptions = (id: number) =>
  queryOptions({ queryKey: pwKeys.pageWithSchema(id), queryFn: () => pw.getPageWithSchema(id) })

/** A template's field schema: the input of `<PageForm create={{ template, parent }}>` */
export const templateSchemaQueryOptions = (name: string) =>
  queryOptions({ queryKey: pwKeys.template(name), queryFn: () => pw.getTemplate(name), staleTime: 5 * 60 * 1000 })
