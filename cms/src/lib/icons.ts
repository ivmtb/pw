import { IconBriefcase, IconLogout, IconPlugConnected, IconServerCog, IconSettings, type Icon } from "@tabler/icons-react"

/**
 * Icons that data files (src/data/*.json) may name, by Tabler name (https://tabler.io/icons).
 * To use another icon in a JSON file, import it here and add it under its Tabler name.
 */
export const icons = {
  briefcase: IconBriefcase,
  logout: IconLogout,
  "plug-connected": IconPlugConnected,
  "server-cog": IconServerCog,
  settings: IconSettings,
} satisfies Record<string, Icon>

export type IconName = keyof typeof icons

export const iconNames = Object.keys(icons) as [IconName, ...IconName[]]
