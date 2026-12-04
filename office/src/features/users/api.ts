import { queryOptions } from "@tanstack/react-query"
import { z } from "zod"

import { api } from "@/lib/api"
import rolesJson from "./roles.json"

/**
 * Users: user management for people with the `user-admin` permission (administrators).
 * Core side: site/modules/UserAdmin/ (`/api/user-admin/`). Core decides who may be seen,
 * changed or deleted and which roles may be given; Office shows what it returns.
 */

export const USER_ADMIN_PERMISSION = "user-admin"

export const userSchema = z.object({
  id: z.number(),
  name: z.string(),
  email: z.string(),
  fields: z.object({
    first_name: z.string().optional(),
    last_name: z.string().optional(),
    phone: z.string().optional(),
  }),
  active: z.boolean(),
  roles: z.array(z.string()),
  created: z.string(),
  modified: z.string(),
  isSelf: z.boolean(),
  access: z.object({ edit: z.boolean(), roles: z.boolean(), delete: z.boolean() }),
})
export type User = z.infer<typeof userSchema>

/** One user from GET /users/{id}/: with the roles the current user may give or take */
export const userDetailSchema = userSchema.extend({ assignableRoles: z.array(z.string()) })
export type UserDetail = z.infer<typeof userDetailSchema>

const userListSchema = z.object({
  items: z.array(userSchema),
  total: z.number(),
  start: z.number(),
  limit: z.number(),
})

const rolesSchema = z.object({ items: z.array(z.string()) })

/** "Anna Smith", else the user name */
export function userDisplayName(user: Pick<User, "name" | "fields">) {
  const full = [user.fields.first_name, user.fields.last_name].filter(Boolean).join(" ")
  return full || user.name
}

// ─── Role labels (roles.json) ──────────────────────────────────────────────

/** Labels and hints for roles, keyed by role name. Roles not listed show their name. */
const roleInfo = z
  .record(z.string(), z.object({ label: z.string(), description: z.string() }))
  .parse(rolesJson)

export function roleLabel(name: string) {
  return roleInfo[name]?.label ?? name
}

export function roleDescription(name: string) {
  return roleInfo[name]?.description ?? ""
}

// ─── List state (URL) ──────────────────────────────────────────────────────

export const userSearchSchema = z.object({
  page: z.number().int().min(1).default(1).catch(1),
  q: z.string().default("").catch(""),
  status: z.enum(["all", "active", "inactive"]).default("all").catch("all"),
  role: z.string().default("").catch(""),
  sort: z
    .enum(["name", "-name", "email", "-email", "last_name", "-last_name", "created", "-created"])
    .default("name")
    .catch("name"),
})
export type UserSearch = z.infer<typeof userSearchSchema>
export const userSearchDefaults: UserSearch = { page: 1, q: "", status: "all", role: "", sort: "name" }

export const PAGE_SIZE = 20

export const userKeys = {
  all: ["users"] as const,
  list: (search: UserSearch) => [...userKeys.all, "list", search] as const,
  detail: (id: number) => [...userKeys.all, "detail", id] as const,
  roles: () => [...userKeys.all, "roles"] as const,
  connections: (id: number) => [...userKeys.all, "connections", id] as const,
}

export const userListQueryOptions = (search: UserSearch) =>
  queryOptions({
    queryKey: userKeys.list(search),
    queryFn: () =>
      api.get("/api/user-admin/users/", userListSchema, {
        q: search.q,
        status: search.status,
        role: search.role,
        sort: search.sort,
        start: (search.page - 1) * PAGE_SIZE,
        limit: PAGE_SIZE,
      }),
  })

export const userQueryOptions = (id: number) =>
  queryOptions({
    queryKey: userKeys.detail(id),
    queryFn: () => api.get(`/api/user-admin/users/${id}/`, userDetailSchema),
  })

/** Roles the current user may give to a new user (also the role filter's choices) */
export const assignableRolesQueryOptions = () =>
  queryOptions({
    queryKey: userKeys.roles(),
    queryFn: async () => (await api.get("/api/user-admin/roles/", rolesSchema)).items,
    staleTime: 5 * 60 * 1000,
  })

// ─── Form ──────────────────────────────────────────────────────────────────

/** Mirrors Core's rules (UserAdmin::rules()); Core validates again. */
const password = z
  .string()
  .min(8, "Use at least 8 characters")
  .max(128, "Use at most 128 characters")
  .regex(/\p{L}/u, "Use at least one letter and one digit")
  .regex(/\d/, "Use at least one letter and one digit")

const baseFormSchema = z.object({
  first_name: z.string().trim().max(100, "Use at most 100 characters"),
  last_name: z.string().trim().max(100, "Use at most 100 characters"),
  email: z.string().trim().min(1, "Enter an email address").pipe(z.email("Enter a valid email address")),
  name: z
    .string()
    .trim()
    .max(128, "Use at most 128 characters")
    .regex(/^([a-z0-9][a-z0-9._-]+)?$/, "Use lowercase letters, digits, dots, dashes and underscores"),
  phone: z
    .string()
    .trim()
    .regex(/^(\+?[0-9 ()./-]{3,30})?$/, "Enter a valid phone number"),
})

/** New user: password required, user name optional (Core makes one from the email) */
export const createUserFormSchema = baseFormSchema.extend({ password })

/** Existing user: an empty password keeps the current one */
export const editUserFormSchema = baseFormSchema.extend({ password: z.union([z.literal(""), password]) })

export type UserFormValues = z.infer<typeof createUserFormSchema>

/** Details only; roles and status have their own drawer and action. Empty password = keep it. */
const toBody = (values: UserFormValues) => ({
  email: values.email,
  name: values.name || undefined,
  first_name: values.first_name,
  last_name: values.last_name,
  phone: values.phone,
  password: values.password || undefined,
})

/** New users start without roles: the roles drawer opens right after (routes/_app/users) */
export function createUser(values: UserFormValues) {
  return api.post("/api/user-admin/users/", { ...toBody(values), roles: [] }, userDetailSchema)
}

export function updateUser(id: number, values: UserFormValues) {
  return api.patch(`/api/user-admin/users/${id}/`, toBody(values), userDetailSchema)
}

export const rolesFormSchema = z.object({ roles: z.array(z.string()) })
export type RolesFormValues = z.infer<typeof rolesFormSchema>

/** Replaces the roles the current user may give; Core keeps the others */
export function updateUserRoles(id: number, values: RolesFormValues) {
  return api.patch(`/api/user-admin/users/${id}/`, { roles: values.roles }, userDetailSchema)
}

export function setUserActive(id: number, active: boolean) {
  return api.patch(`/api/user-admin/users/${id}/`, { active }, userDetailSchema)
}

export function deleteUser(id: number) {
  return api.delete(`/api/user-admin/users/${id}/`)
}

// ─── Connected apps (OAuth) and API key ────────────────────────────────────

const connectionSchema = z.object({
  id: z.number(),
  app: z.string(),
  appUri: z.string().nullable(),
  server: z.string(),
  connected: z.string(),
  lastUsed: z.string().nullable(),
})
export type Connection = z.infer<typeof connectionSchema>

const connectionsSchema = z.object({
  /** Core's Oauth module is installed */
  oauth: z.boolean(),
  apps: z.array(connectionSchema),
  /** available: API keys are set up for users (Auth's api_key field) */
  apiKey: z.object({ available: z.boolean(), active: z.boolean() }),
})

export const userConnectionsQueryOptions = (id: number) =>
  queryOptions({
    queryKey: userKeys.connections(id),
    queryFn: () => api.get(`/api/user-admin/users/${id}/connections/`, connectionsSchema),
  })

export function disconnectUserApp(userId: number, connectionId: number) {
  return api.delete(`/api/user-admin/users/${userId}/connections/${connectionId}/`)
}

/** A new personal API key, returned once */
export function generateUserApiKey(userId: number) {
  return api.post(`/api/user-admin/users/${userId}/api-key/`, {}, z.object({ key: z.string() }))
}

export function revokeUserApiKey(userId: number) {
  return api.delete(`/api/user-admin/users/${userId}/api-key/`)
}

/** Tabs of a user's screen, in the URL: /users/12?tab=roles */
export const userTabs = ["details", "roles", "apps"] as const
export type UserTab = (typeof userTabs)[number]
