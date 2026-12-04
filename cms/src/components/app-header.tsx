import { Fragment } from "react"
import { Link, useMatches } from "@tanstack/react-router"

import {
  Breadcrumb,
  BreadcrumbItem,
  BreadcrumbLink,
  BreadcrumbList,
  BreadcrumbPage,
  BreadcrumbSeparator,
} from "@/components/ui/breadcrumb"
import { HeaderActionsSlot } from "@/components/header-actions"
import { Separator } from "@/components/ui/separator"
import { SidebarTrigger } from "@/components/ui/sidebar"

/**
 * Top bar of the main area: sidebar toggle and a breadcrumb from routes' `staticData.title`
 * (or `{ crumb }` from their loader)
 * on the left, the current page's <HeaderActions> on the right.
 */
export function AppHeader() {
  const crumbs = useMatches({
    select: (matches) =>
      matches
        .map((match) => ({
          // Static title, or a name the route's loader returns ({ crumb }) such as a page title
          title: match.staticData.title ?? (match.loaderData as { crumb?: string } | undefined)?.crumb,
          path: match.pathname,
        }))
        .filter((crumb): crumb is { title: string; path: string } => !!crumb.title),
  })

  return (
    <header className="sticky top-0 z-10 flex h-12 shrink-0 items-center gap-2 border-b bg-background px-4">
      <SidebarTrigger className="-ml-1" />
      <Separator orientation="vertical" className="mr-2 data-[orientation=vertical]:h-4" />
      <Breadcrumb className="min-w-0">
        <BreadcrumbList>
          {crumbs.map((crumb, index) => (
            <Fragment key={crumb.path}>
              {index > 0 && <BreadcrumbSeparator />}
              <BreadcrumbItem>
                {index === crumbs.length - 1 ? (
                  <BreadcrumbPage>{crumb.title}</BreadcrumbPage>
                ) : (
                  <BreadcrumbLink render={<Link to={crumb.path} />}>{crumb.title}</BreadcrumbLink>
                )}
              </BreadcrumbItem>
            </Fragment>
          ))}
        </BreadcrumbList>
      </Breadcrumb>
      <HeaderActionsSlot />
    </header>
  )
}
