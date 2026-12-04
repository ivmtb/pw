import { createFileRoute, redirect } from "@tanstack/react-router"

export const Route = createFileRoute("/_app/$site/")({
  beforeLoad: ({ params }) => {
    throw redirect({ to: "/$site/pages", params })
  },
})
