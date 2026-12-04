import { useMemo, useState } from "react"
import { keepPreviousData, useQuery } from "@tanstack/react-query"
import { createFileRoute, Link, stripSearchParams } from "@tanstack/react-router"
import { functionalUpdate, useTable, type SortingState, type Updater } from "@tanstack/react-table"
import { IconPlus } from "@tabler/icons-react"

import { DataTable, dataTableFeatures, sortToState, stateToSort } from "@/components/data-table"
import { PageHeader } from "@/components/page-header"
import { SearchBox } from "@/components/search-box"
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardFooter } from "@/components/ui/card"
import { Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyTitle } from "@/components/ui/empty"
import { Select, SelectContent, SelectGroup, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select"
import {
  assignableRolesQueryOptions,
  PAGE_SIZE,
  roleLabel,
  userListQueryOptions,
  userSearchDefaults,
  userSearchSchema,
  type User,
  type UserSearch,
} from "@/features/users/api"
import { userColumns } from "@/features/users/columns"
import { DeleteUserDialog, ToggleActiveDialog } from "@/features/users/user-status-dialogs"

/** Users list. Page, search, filters and sort live in the URL: ?q=anna&status=active&role=office-user */
export const Route = createFileRoute("/_app/users/")({
  staticData: { title: "Users" },
  validateSearch: userSearchSchema,
  search: { middlewares: [stripSearchParams(userSearchDefaults)] },
  loaderDeps: ({ search }) => search,
  loader: ({ context, deps }) => context.queryClient.prefetchQuery(userListQueryOptions(deps)),
  component: UsersPage,
})

const emptyUsers: User[] = []

const statusOptions = [
  { value: "all", label: "All statuses" },
  { value: "active", label: "Active" },
  { value: "inactive", label: "Inactive" },
] as const

function UsersPage() {
  const search = Route.useSearch()
  const navigate = Route.useNavigate()
  const { data, isPending, isError, isPlaceholderData } = useQuery({
    ...userListQueryOptions(search),
    placeholderData: keepPreviousData,
  })
  const { data: roles = [] } = useQuery(assignableRolesQueryOptions())

  const [toggling, setToggling] = useState<User | null>(null)
  const [deleting, setDeleting] = useState<User | null>(null)

  const setSearch = (next: Partial<UserSearch>) =>
    navigate({ search: (prev) => ({ ...prev, ...next }), replace: true })

  const columns = useMemo(
    () =>
      userColumns({
        onToggleActive: setToggling,
        onDelete: setDeleting,
      }),
    []
  )
  const sorting = useMemo(() => sortToState(search.sort), [search.sort])

  const table = useTable({
    features: dataTableFeatures,
    columns,
    data: data?.items ?? emptyUsers,
    getRowId: (row) => String(row.id),
    manualSorting: true,
    enableSortingRemoval: false,
    state: { sorting },
    onSortingChange: (updater: Updater<SortingState>) => {
      const sort = stateToSort(functionalUpdate(updater, sorting))
      setSearch({ sort: userSearchSchema.shape.sort.parse(sort), page: 1 })
    },
  })

  const filtered = !!(search.q || search.role || search.status !== "all")
  const total = data?.total ?? 0
  const pageCount = Math.max(1, Math.ceil(total / PAGE_SIZE))
  const firstRow = total ? (search.page - 1) * PAGE_SIZE + 1 : 0
  const lastRow = Math.min(search.page * PAGE_SIZE, total)

  const roleItems = [{ value: "", label: "All roles" }, ...roles.map((role) => ({ value: role, label: roleLabel(role) }))]

  return (
    <>
      <PageHeader
        title="Users"
        description="People who can log in to Office and the other apps, and what they can do there."
        actions={
          <Button nativeButton={false} render={<Link to="/users/new" />}>
            <IconPlus data-icon="inline-start" />
            Add user
          </Button>
        }
      />

      <div className="flex flex-wrap items-center gap-2">
        <SearchBox
          value={search.q}
          onChange={(q) => setSearch({ q, page: 1 })}
          placeholder="Search by name or email"
          label="Search users"
        />
        <Select
          items={statusOptions}
          value={search.status}
          onValueChange={(status) => status && setSearch({ status, page: 1 })}
        >
          <SelectTrigger className="w-40" aria-label="Status">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectGroup>
              {statusOptions.map((option) => (
                <SelectItem key={option.value} value={option.value}>
                  {option.label}
                </SelectItem>
              ))}
            </SelectGroup>
          </SelectContent>
        </Select>
        <Select items={roleItems} value={search.role} onValueChange={(role) => setSearch({ role: role ?? "", page: 1 })}>
          <SelectTrigger className="w-48" aria-label="Role">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectGroup>
              {roleItems.map((option) => (
                <SelectItem key={option.value || "all"} value={option.value}>
                  {option.label}
                </SelectItem>
              ))}
            </SelectGroup>
          </SelectContent>
        </Select>
      </div>

      {isError ? (
        <Alert variant="destructive">
          <AlertTitle>Couldn't load users</AlertTitle>
          <AlertDescription>Reload the page. If it keeps failing, check that Core is running.</AlertDescription>
        </Alert>
      ) : (
        <Card className="gap-0 py-0">
          <CardContent className={isPlaceholderData ? "px-0 opacity-60" : "px-0"}>
            <DataTable
              table={table}
              isLoading={isPending}
              empty={
                <Empty>
                  <EmptyHeader>
                    <EmptyTitle>{filtered ? "No users match" : "No users yet"}</EmptyTitle>
                    <EmptyDescription>
                      {filtered ? "Try another word or clear the filters." : "Add the people who work in Office."}
                    </EmptyDescription>
                  </EmptyHeader>
                  <EmptyContent>
                    {filtered ? (
                      <Button variant="outline" onClick={() => setSearch(userSearchDefaults)}>
                        Clear filters
                      </Button>
                    ) : (
                      <Button nativeButton={false} render={<Link to="/users/new" />}>
                        Add user
                      </Button>
                    )}
                  </EmptyContent>
                </Empty>
              }
            />
          </CardContent>
          {total > 0 && (
            <CardFooter className="flex items-center justify-between gap-4 border-t py-3 text-xs text-muted-foreground">
              <span className="tabular-nums">
                {firstRow}–{lastRow} of {total}
              </span>
              <div className="flex items-center gap-2">
                <Button
                  variant="outline"
                  size="sm"
                  disabled={search.page <= 1}
                  nativeButton={false}
                  render={<Link to="." search={(prev) => ({ ...prev, page: search.page - 1 })} />}
                >
                  Previous
                </Button>
                <Button
                  variant="outline"
                  size="sm"
                  disabled={search.page >= pageCount}
                  nativeButton={false}
                  render={<Link to="." search={(prev) => ({ ...prev, page: search.page + 1 })} />}
                >
                  Next
                </Button>
              </div>
            </CardFooter>
          )}
        </Card>
      )}

      <ToggleActiveDialog user={toggling} onOpenChange={(open) => !open && setToggling(null)} />
      <DeleteUserDialog user={deleting} onOpenChange={(open) => !open && setDeleting(null)} />
    </>
  )
}
