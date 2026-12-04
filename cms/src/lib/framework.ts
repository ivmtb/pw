import { queryOptions } from "@tanstack/react-query"
import { z } from "zod"

import { api } from "@/lib/api"

/**
 * Shell data from Core's Framework module (`GET /api/framework/office/`): site name and the
 * links to the ProcessWire admin and Office the user may use (null otherwise).
 */
const shellSchema = z.object({
  siteName: z.string(),
  logo: z.string().nullable(),
  /** The project's accent color (#rrggbb), null for the default green (lib/accent.ts) */
  theme: z.object({ accent: z.string().nullable() }).optional(),
  /** MCP: whether AI apps sign in with OAuth (Oauth module) */
  mcp: z.object({ url: z.string().nullable(), oauth: z.boolean() }).optional(),
  links: z.object({
    admin: z.string().nullable(),
    profile: z.string().nullable(),
    /** Office, null when OFFICE_URL isn't set */
    office: z.string().nullable().optional(),
  }).loose(),
}).loose()

export const shellQueryOptions = queryOptions({
  queryKey: ["framework", "shell"],
  queryFn: () => api.get("/api/framework/office/", shellSchema),
  staleTime: 5 * 60 * 1000,
})
