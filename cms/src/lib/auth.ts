import { queryOptions } from "@tanstack/react-query"
import { z } from "zod"

import { api, ApiError, setCsrfToken } from "@/lib/api"

/**
 * Session auth against Core's Auth module (`/api/auth/*`).
 * See site/modules/Auth/AGENTS.md for the response shapes.
 */

const templateAccess = z.object({
  label: z.string(),
  inherited: z.boolean(),
  view: z.boolean().nullable(),
  edit: z.boolean().nullable(),
  create: z.boolean().nullable(),
  addChildren: z.boolean().nullable(),
  delete: z.boolean().nullable(),
})

export const meSchema = z.object({
  authenticated: z.boolean(),
  user: z
    .object({
      id: z.number(),
      name: z.string(),
      email: z.string(),
      language: z.object({ name: z.string(), title: z.string() }).nullable(),
      created: z.string(),
      modified: z.string(),
      fields: z.record(z.string(), z.unknown()),
    })
    .nullable(),
  access: z
    .object({
      isSuperuser: z.boolean(),
      roles: z.array(z.string()),
      permissions: z.array(z.string()),
      templates: z.record(z.string(), templateAccess),
      fields: z.record(z.string(), z.object({ view: z.boolean(), edit: z.boolean() })),
    })
    .nullable(),
})

export type Me = z.infer<typeof meSchema>
export type TemplateAction = "view" | "edit" | "create" | "addChildren" | "delete"

const guest: Me = { authenticated: false, user: null, access: null }

/** The current user, or a guest object when not logged in (401 is not an error here). */
export const meQueryOptions = queryOptions({
  queryKey: ["auth", "me"],
  queryFn: async (): Promise<Me> => {
    try {
      return await api.get("/api/auth/me/", meSchema)
    } catch (error) {
      if (error instanceof ApiError && error.status === 401) return guest
      throw error
    }
  },
  staleTime: 5 * 60 * 1000,
})

/** `login` is an email address or a ProcessWire user name; Core decides which by the "@". */
export const loginSchema = z.object({
  login: z
    .string()
    .trim()
    .min(1, "Enter your email or user name")
    .refine((v) => !v.includes("@") || z.email().safeParse(v).success, "Enter a valid email address"),
  password: z.string().min(1, "Enter your password"),
})

export type LoginInput = z.infer<typeof loginSchema>

const loginResponseSchema = meSchema.extend({
  success: z.boolean(),
  csrf: z.object({ tokenName: z.string(), tokenValue: z.string() }),
})

export async function login(input: LoginInput): Promise<Me> {
  const data = await api.post("/api/auth/login/", input, loginResponseSchema)
  setCsrfToken(data.csrf.tokenValue)
  return meSchema.parse(data)
}

export async function logout() {
  await api.post("/api/auth/logout/", {})
  setCsrfToken(null)
}

/** Whether the user may perform an action on pages of a template (ProcessWire template access). */
export function can(me: Me | undefined, template: string, action: TemplateAction) {
  return !!me?.access && (me.access.isSuperuser || me.access.templates[template]?.[action] === true)
}

/** Whether the user has a ProcessWire permission (through any role). */
export function hasPermission(me: Me | undefined, name: string) {
  return !!me?.access && (me.access.isSuperuser || me.access.permissions.includes(name))
}

/** Display name: a `first_name`/`last_name` user field when present, else the user name. */
export function displayName(me: Me | undefined) {
  const fields = me?.user?.fields ?? {}
  const full = [fields.first_name, fields.last_name].filter((v) => typeof v === "string" && v).join(" ")
  return full || me?.user?.name || "Guest"
}

export function initials(name: string) {
  const parts = name.split(/[\s._-]+/).filter(Boolean)
  return ((parts[0]?.[0] ?? "") + (parts[1]?.[0] ?? parts[0]?.[1] ?? "")).toUpperCase() || "?"
}
