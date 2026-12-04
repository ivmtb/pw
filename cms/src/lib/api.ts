import type { z } from "zod"

/**
 * Core API client.
 *
 * - Session cookies: every request is sent with `credentials: "include"`, so it works
 *   same-origin (dev proxy) and cross-origin (production, Auth CORS with credentials).
 * - CSRF: state-changing requests carry `X-CSRF-Token`. The token comes from the login
 *   response or `GET /api/auth/csrf/`, and is refreshed once when Core answers 403.
 * - Errors: non-2xx responses throw `ApiError` with Core's `message` and per-field `errors`.
 * - Validation: pass a zod schema to check and type the response.
 */

const API_URL = (import.meta.env.VITE_API_URL ?? "").replace(/\/$/, "")

export class ApiError extends Error {
  status: number
  errors: Record<string, string>

  constructor(status: number, message: string, errors: Record<string, string> = {}) {
    super(message)
    this.name = "ApiError"
    this.status = status
    this.errors = errors
  }
}

let csrfToken: string | null = null

export function setCsrfToken(token: string | null) {
  csrfToken = token
}

async function fetchCsrfToken(): Promise<string> {
  const data = await request<{ tokenValue: string }>("GET", "/api/auth/csrf/")
  csrfToken = data.tokenValue
  return csrfToken
}

type Method = "GET" | "POST" | "PATCH" | "PUT" | "DELETE"

type Query = Record<string, string | number | boolean | null | undefined>

export function apiUrl(path: string, query?: Query) {
  const url = new URL(API_URL + path, window.location.origin)
  for (const [key, value] of Object.entries(query ?? {})) {
    if (value !== undefined && value !== null && value !== "") url.searchParams.set(key, String(value))
  }
  return API_URL ? url.toString() : url.pathname + url.search
}

async function request<T>(
  method: Method,
  path: string,
  options: { query?: Query; body?: unknown; form?: FormData; retried?: boolean } = {}
): Promise<T> {
  const headers: Record<string, string> = { Accept: "application/json" }
  const isWrite = method !== "GET"
  // FormData (uploads) sets its own multipart Content-Type with the boundary
  if (options.body !== undefined) headers["Content-Type"] = "application/json"
  if (isWrite) headers["X-CSRF-Token"] = csrfToken ?? (await fetchCsrfToken())

  const response = await fetch(apiUrl(path, options.query), {
    method,
    headers,
    credentials: "include",
    // Never answer from the browser's HTTP cache: TanStack Query caches data, and a cached
    // GET /api/auth/csrf/ from before login would make every write fail with a CSRF 403
    cache: "no-store",
    body: options.form ?? (options.body === undefined ? undefined : JSON.stringify(options.body)),
  })

  if (response.status === 204) return undefined as T

  const data = await response.json().catch(() => null)

  if (!response.ok) {
    // An expired or reset CSRF token: fetch a fresh one and try once more
    if (response.status === 403 && isWrite && !options.retried && /csrf/i.test(data?.message ?? "")) {
      csrfToken = null
      return request<T>(method, path, { ...options, retried: true })
    }
    throw new ApiError(response.status, data?.message ?? response.statusText, data?.errors ?? {})
  }

  return data as T
}

function parse<S extends z.ZodType>(schema: S | undefined, data: unknown): z.infer<S> {
  return (schema ? schema.parse(data) : data) as z.infer<S>
}

export const api = {
  get: async <S extends z.ZodType>(path: string, schema?: S, query?: Query) =>
    parse(schema, await request("GET", path, { query })) as z.infer<S>,
  post: async <S extends z.ZodType>(path: string, body: unknown, schema?: S) =>
    parse(schema, await request("POST", path, { body })) as z.infer<S>,
  patch: async <S extends z.ZodType>(path: string, body: unknown, schema?: S) =>
    parse(schema, await request("PATCH", path, { body })) as z.infer<S>,
  delete: (path: string) => request<unknown>("DELETE", path),
  /** multipart/form-data POST (file uploads) */
  upload: async <S extends z.ZodType>(path: string, form: FormData, schema?: S) =>
    parse(schema, await request("POST", path, { form })) as z.infer<S>,
}
