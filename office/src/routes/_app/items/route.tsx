import { createFileRoute, Outlet } from "@tanstack/react-router"

/** /items/… : list, new, edit. Gives the breadcrumb its "Blueprint items" step. */
export const Route = createFileRoute("/_app/items")({
  staticData: { title: "Blueprint items" },
  component: Outlet,
})
