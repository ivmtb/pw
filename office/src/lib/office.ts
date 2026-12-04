import { queryOptions } from "@tanstack/react-query"
import { z } from "zod"

import { api } from "@/lib/api"

/**
 * Shell data from Core: `GET /api/framework/office/` (site/modules/Framework/api/office.get.php).
 * `settings` and each link are null when Core says the user may not use them.
 */
const officeSchema = z.object({
  siteName: z.string(),
  logo: z.string().nullable(),
  /** The page whose fields make up the Settings screen, or null if the user may not edit it */
  settings: z.object({ pageId: z.number(), template: z.string() }).nullable(),
  /** The project's accent color (#rrggbb), null for the default green (lib/accent.ts) */
  theme: z.object({ accent: z.string().nullable() }).optional(),
  /** The application's MCP server: its URL for users who may connect AI apps (mcp-use), and whether they sign in with OAuth */
  mcp: z.object({ url: z.string().nullable(), oauth: z.boolean() }).optional(),
  links: z.object({
    admin: z.string().nullable(),
    profile: z.string().nullable(),
    /** The PWA, null until Core's APP_URL is set */
    app: z.string().nullable(),
    /** The CMS app (Cms module), null until Core's CMS_URL is set or when the user can't use it */
    cms: z.string().nullable().optional(),
  }).loose(),
})

export type Office = z.infer<typeof officeSchema>

export const officeQueryOptions = queryOptions({
  queryKey: ["office"],
  queryFn: () => api.get("/api/framework/office/", officeSchema),
  staleTime: 10 * 60 * 1000,
})
