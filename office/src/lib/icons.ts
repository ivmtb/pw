import {
  IconBriefcase,
  IconDeviceMobile,
  IconLayoutDashboard,
  IconLogout,
  IconPlugConnected,
  IconServerCog,
  IconSettings,
  IconStack2,
  IconUserCircle,
  IconUsers,
  IconWorld,
  type Icon,
} from "@tabler/icons-react"

/**
 * Icons that data files (src/data/*.json, features' *.json) may name. Names are Tabler's
 * (https://tabler.io/icons), e.g. "layout-dashboard" → IconLayoutDashboard.
 * To use another icon in a JSON file, import it here and add it under its Tabler name.
 * (Listing them keeps the bundle small: only these icons are included.)
 */
export const icons = {
  briefcase: IconBriefcase,
  "device-mobile": IconDeviceMobile,
  "layout-dashboard": IconLayoutDashboard,
  logout: IconLogout,
  "plug-connected": IconPlugConnected,
  "server-cog": IconServerCog,
  settings: IconSettings,
  "stack-2": IconStack2,
  "user-circle": IconUserCircle,
  users: IconUsers,
  world: IconWorld,
} satisfies Record<string, Icon>

export type IconName = keyof typeof icons

export const iconNames = Object.keys(icons) as [IconName, ...IconName[]]
