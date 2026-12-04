import { z } from "zod"

import { iconNames } from "@/lib/icons"
import appsJson from "./apps.json"
import userMenuJson from "./user-menu.json"

/**
 * App-wide data that people edit (user menu, other apps). Each JSON file in this folder has a zod schema here and is
 * parsed when the app loads; components import the parsed values from "@/data".
 * The sidebar is not a data file: it lists the current website's pages, collections and
 * menus, which come from Core (GET /api/cms/me/websites/).
 */

const icon = z.enum(iconNames)

const userMenuItemSchema = z.discriminatedUnion("type", [
  /** A ProcessWire admin link from GET /api/framework/office/ → links (hidden when Core returns null) */
  z.object({ type: z.literal("external"), label: z.string(), icon, link: z.enum(["admin", "profile"]) }),
  /** The current website's settings page; only for website admins, only inside a website */
  z.object({ type: z.literal("website-settings"), label: z.string(), icon }),
  /** AI apps connected with OAuth (a dialog); only for users who may connect them (cms-mcp-use) */
  z.object({ type: z.literal("connected-apps"), label: z.string(), icon }),
  /** Light/dark mode switch (label and icon follow the current mode) */
  z.object({ type: z.literal("theme") }),
  z.object({ type: z.literal("logout"), label: z.string(), icon }),
])
export type UserMenuItem = z.infer<typeof userMenuItemSchema>

export const userMenu = z.object({ groups: z.array(z.array(userMenuItemSchema)) }).parse(userMenuJson)

// ─── apps.json ─────────────────────────────────────────────────────────────

/**
 * Other apps, at the top of the website dropdown: each links to GET /api/framework/office/ →
 * links[app] in a new tab, and is left out when Core returns null.
 */
const appsSchema = z.object({
  items: z.array(
    z.object({
      label: z.string(),
      description: z.string().optional(),
      icon,
      app: z.enum(["admin", "office"]),
    })
  ),
})
export type AppEntry = z.infer<typeof appsSchema>["items"][number]

export const apps = appsSchema.parse(appsJson)
