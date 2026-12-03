import { useQuery, useSuspenseQuery } from "@tanstack/react-query"
import { createFileRoute, Link } from "@tanstack/react-router"

import { PageHeader } from "@/components/page-header"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardAction, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { Empty, EmptyDescription, EmptyHeader, EmptyTitle } from "@/components/ui/empty"
import { Skeleton } from "@/components/ui/skeleton"
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table"
import { dashboardStats, ITEM_TEMPLATE, itemStatsQueryOptions } from "@/features/blueprint/api"
import { can, displayName, meQueryOptions } from "@/lib/auth"
import { formatDateTime } from "@/lib/format"

export const Route = createFileRoute("/_app/")({
  staticData: { title: "Dashboard" },
  component: DashboardPage,
})

function DashboardPage() {
  const { data: me } = useSuspenseQuery(meQueryOptions)
  const canViewItems = can(me, ITEM_TEMPLATE, "view")

  return (
    <>
      <PageHeader title={`Hello, ${displayName(me)}`} description="What changed in your records this week." />
      {canViewItems ? <ItemsOverview /> : <NoRecords />}
    </>
  )
}

function ItemsOverview() {
  const { data, isPending, isError } = useQuery(itemStatsQueryOptions())


  return (
    <div className="grid gap-4 lg:grid-cols-3">
      {dashboardStats.map((stat) => (
        <Card key={stat.label}>
          <CardHeader>
            <CardDescription>{stat.label}</CardDescription>
            <CardTitle className="text-3xl font-semibold tabular-nums">
              {isPending ? <Skeleton className="h-8 w-16" /> : isError ? "–" : data?.[stat.value]}
            </CardTitle>
          </CardHeader>
          <CardContent className="text-xs text-muted-foreground">{stat.hint}</CardContent>
        </Card>
      ))}

      <Card className="lg:col-span-3">
        <CardHeader>
          <CardTitle>Recently changed</CardTitle>
          <CardDescription>The last five items edited this week.</CardDescription>
          <CardAction>
            <Button variant="outline" size="sm" nativeButton={false} render={<Link to="/items" />}>
              View all items
            </Button>
          </CardAction>
        </CardHeader>
        <CardContent>
          {isPending ? (
            <div className="flex flex-col gap-2">
              {Array.from({ length: 3 }, (_, i) => (
                <Skeleton key={i} className="h-8 w-full" />
              ))}
            </div>
          ) : !data?.recent.length ? (
            <Empty>
              <EmptyHeader>
                <EmptyTitle>Nothing changed this week</EmptyTitle>
                <EmptyDescription>Items you add or edit show up here.</EmptyDescription>
              </EmptyHeader>
            </Empty>
          ) : (
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Title</TableHead>
                  <TableHead>Status</TableHead>
                  <TableHead className="text-right">Changed</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {data.recent.map((item) => (
                  <TableRow key={item.id}>
                    <TableCell className="font-medium">{item.title || "Untitled"}</TableCell>
                    <TableCell>
                      <Badge variant={item.published ? "default" : "outline"}>
                        {item.published ? "Published" : "Draft"}
                      </Badge>
                    </TableCell>
                    <TableCell className="text-right text-muted-foreground tabular-nums">
                      {formatDateTime(item.modified)}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          )}
        </CardContent>
      </Card>
    </div>
  )
}

function NoRecords() {
  return (
    <Card>
      <CardContent>
        <Empty>
          <EmptyHeader>
            <EmptyTitle>No records to show</EmptyTitle>
            <EmptyDescription>Your account can't see any records yet. Ask an administrator for access.</EmptyDescription>
          </EmptyHeader>
        </Empty>
      </CardContent>
    </Card>
  )
}
