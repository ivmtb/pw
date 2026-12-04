import { z } from "zod"

import type { FileRouteTypes } from "@/routeTree.gen"
import { iconNames } from "@/lib/icons"
import appsJson from "./apps.json"
import sidebarJson from "./sidebar.json"
import userMenuJson from "./user-menu.json"

/**
 * App-wide data that people edit: navigation, menus and the app switcher. Each JSON file in this folder has a
 * zod schema here and is parsed when the app loads, so a mistake (unknown icon, missing
 * label) fails loudly at startup instead of rendering wrong. Components import the parsed
 * values from "@/data", never the JSON directly.
 *
 * Feature-specific data lives in its feature folder (e.g. features/blueprint/dashboard-stats.json),
 * with its schema next to it. See office/AGENTS.md → "Data files".
 */

/** A route of this app, e.g. "/items". Checked against the router in dev (app-sidebar). */
export type AppPath = FileRouteTypes["to"]
const appPath = z.string().startsWith("/").transform((v) => v as AppPath)

const icon = z.enum(iconNames)

/** Who sees an entry. Core decides; this only hides what the user can't use. */
export const accessSchema = z.union([
  z.object({ template: z.string(), action: z.enum(["view", "edit", "create", "addChildren", "delete"]) }),
  z.object({ permission: z.string() }),
])
export type Access = z.infer<typeof accessSchema>

// ─── sidebar.json ──────────────────────────────────────────────────────────

const sidebarSchema = z.object({
  groups: z.array(
    z.object({
      label: z.string(),
      items: z.array(
        z.object({
          title: z.string(),
          to: appPath,
          icon,
          /** Active only on this exact path (the dashboard); otherwise also on sub-pages */
          exact: z.boolean().optional(),
          access: accessSchema.optional(),
        })
      ),
    })
  ),
})
export type SidebarItem = z.infer<typeof sidebarSchema>["groups"][number]["items"][number]

export const sidebar = sidebarSchema.parse(sidebarJson)

// ─── user-menu.json ────────────────────────────────────────────────────────

const userMenuItemSchema = z.discriminatedUnion("type", [
  /** A screen in Office. `requires: "settings"` shows it only when Core offers a settings page */
  z.object({ type: z.literal("link"), label: z.string(), icon, to: appPath, requires: z.enum(["settings"]).optional() }),
  /** A ProcessWire admin link from GET /api/framework/office/ → links (hidden when Core returns null) */
  z.object({ type: z.literal("external"), label: z.string(), icon, link: z.enum(["admin", "profile"]) }),
  /** AI apps connected with OAuth (a dialog); only for users who may connect them (mcp-use) */
  z.object({ type: z.literal("connected-apps"), label: z.string(), icon }),
  /** Light/dark mode switch (label and icon follow the current mode) */
  z.object({ type: z.literal("theme") }),
  z.object({ type: z.literal("logout"), label: z.string(), icon }),
])
export type UserMenuItem = z.infer<typeof userMenuItemSchema>

export const userMenu = z.object({ groups: z.array(z.array(userMenuItemSchema)) }).parse(userMenuJson)

// ─── apps.json ─────────────────────────────────────────────────────────────

/**
 * The app switcher in the sidebar header. `app: "office"` is this app (shown as current);
 * "cms" is the CMS app (Core's CMS_URL, only for users who may edit websites);
 * the others link to GET /api/framework/office/ → links[app] and are hidden when Core returns null.
 */
const appsSchema = z.object({
  items: z.array(
    z.object({
      label: z.string(),
      description: z.string().optional(),
      icon,
      app: z.enum(["office", "app", "cms", "admin"]),
    })
  ),
})
export type AppEntry = z.infer<typeof appsSchema>["items"][number]

export const apps = appsSchema.parse(appsJson)
