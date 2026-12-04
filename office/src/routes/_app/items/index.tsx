import { useEffect, useMemo, useState } from "react"
import { keepPreviousData, useQuery, useSuspenseQuery } from "@tanstack/react-query"
import { createFileRoute, Link, stripSearchParams } from "@tanstack/react-router"
import { functionalUpdate, useTable, type SortingState, type Updater } from "@tanstack/react-table"
import { IconPlus, IconSearch } from "@tabler/icons-react"

import { BulkActionBar } from "@/components/bulk-actions"
import { DataTable, dataTableFeatures, selectColumn, sortToState, stateToSort, useRowSelection } from "@/components/data-table"
import { PageHeader } from "@/components/page-header"
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardFooter } from "@/components/ui/card"
import { Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyTitle } from "@/components/ui/empty"
import { InputGroup, InputGroupAddon, InputGroupInput } from "@/components/ui/input-group"
import {
  ITEM_TEMPLATE,
  itemKeys,
  itemListQueryOptions,
  itemSearchDefaults,
  itemSearchSchema,
  PAGE_SIZE,
  type Item,
  type ItemSearch,
} from "@/features/blueprint/api"
import { itemBulkActions } from "@/features/blueprint/bulk-actions"
import { itemColumns } from "@/features/blueprint/columns"
import { DeleteItemDialog } from "@/features/blueprint/delete-item-dialog"
import { ItemFormDialog } from "@/features/blueprint/item-form-dialog"
import { can, meQueryOptions } from "@/lib/auth"

/** Blueprint items list. Page, search and sort live in the URL: ?page=2&q=foo&sort=-created */
export const Route = createFileRoute("/_app/items/")({
  staticData: { title: "Blueprint items" },
  validateSearch: itemSearchSchema,
  // Keep URLs short: default values are left out (/items instead of /items?page=1&q=&sort=-created)
  search: { middlewares: [stripSearchParams(itemSearchDefaults)] },
  loaderDeps: ({ search }) => search,
  loader: ({ context, deps }) => context.queryClient.prefetchQuery(itemListQueryOptions(deps)),
  component: ItemsPage,
})

const emptyItems: Item[] = []

function ItemsPage() {
  const search = Route.useSearch()
  const navigate = Route.useNavigate()
  const { data: me } = useSuspenseQuery(meQueryOptions)
  const { data, isPending, isError, isPlaceholderData } = useQuery({
    ...itemListQueryOptions(search),
    placeholderData: keepPreviousData,
  })

  const [editing, setEditing] = useState<Item | null>(null)
  const [deleting, setDeleting] = useState<Item | null>(null)

  const setSearch = (next: Partial<ItemSearch>) =>
    navigate({ search: (prev) => ({ ...prev, ...next }), replace: true })

  // Bulk actions (checkboxes + bar) only for users who may change items at all
  const canBulk = can(me, ITEM_TEMPLATE, "edit") || can(me, ITEM_TEMPLATE, "delete")
  const columns = useMemo(() => {
    const base = itemColumns({ onEdit: setEditing, onDelete: setDeleting })
    return canBulk ? [selectColumn<Item>(), ...base] : base
  }, [canBulk])
  const sorting = useMemo(() => sortToState(search.sort), [search.sort])
  const { rowSelection, ...selectionOptions } = useRowSelection(search)

  const table = useTable({
    features: dataTableFeatures,
    columns,
    data: data?.items ?? emptyItems,
    getRowId: (row) => String(row.id),
    manualSorting: true,
    enableSortingRemoval: false,
    state: { sorting, rowSelection },
    ...selectionOptions,
    // A row is selectable when at least one bulk action applies to it
    enableRowSelection: (row) => itemBulkActions.some((action) => !action.appliesTo || action.appliesTo(row.original)),
    onSortingChange: (updater: Updater<SortingState>) => {
      const sort = stateToSort(functionalUpdate(updater, sorting))
      setSearch({ sort: itemSearchSchema.shape.sort.parse(sort), page: 1 })
    },
  })

  const canCreate = can(me, ITEM_TEMPLATE, "create")
  const total = data?.total ?? 0
  const pageCount = Math.max(1, Math.ceil(total / PAGE_SIZE))
  const firstRow = total ? (search.page - 1) * PAGE_SIZE + 1 : 0
  const lastRow = Math.min(search.page * PAGE_SIZE, total)

  return (
    <>
      <PageHeader
        title="Blueprint items"
        description="Demo records from the Blueprint module. Copy this screen for your own records."
        actions={
          canCreate && (
            <Button nativeButton={false} render={<Link to="/items/new" />}>
              <IconPlus data-icon="inline-start" />
              New item
            </Button>
          )
        }
      />

      <SearchBox value={search.q} onChange={(q) => setSearch({ q, page: 1 })} />

      {isError ? (
        <Alert variant="destructive">
          <AlertTitle>Couldn't load items</AlertTitle>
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
                    <EmptyTitle>{search.q ? "No items match your search" : "No items yet"}</EmptyTitle>
                    <EmptyDescription>
                      {search.q ? "Try another word or clear the search." : canCreate ? "Add the first one." : "Items appear here once someone adds them."}
                    </EmptyDescription>
                  </EmptyHeader>
                  {(search.q || canCreate) && (
                    <EmptyContent>
                      {search.q ? (
                        <Button variant="outline" onClick={() => setSearch({ q: "", page: 1 })}>
                          Clear search
                        </Button>
                      ) : (
                        <Button nativeButton={false} render={<Link to="/items/new" />}>
                          New item
                        </Button>
                      )}
                    </EmptyContent>
                  )}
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

      {canBulk && <BulkActionBar table={table} actions={itemBulkActions} invalidates={[itemKeys.all]} />}

      <ItemFormDialog item={editing} onOpenChange={(open) => !open && setEditing(null)} />
      <DeleteItemDialog item={deleting} onOpenChange={(open) => !open && setDeleting(null)} />
    </>
  )
}

/** Search field that updates the URL 300 ms after typing stops. */
function SearchBox({ value, onChange }: { value: string; onChange: (value: string) => void }) {
  const [text, setText] = useState(value)
  const [synced, setSynced] = useState(value)

  // The URL changed from elsewhere (back button, "Clear search"): show its value
  if (value !== synced) {
    setSynced(value)
    setText(value)
  }

  useEffect(() => {
    if (text === value) return
    const timer = setTimeout(() => onChange(text), 300)
    return () => clearTimeout(timer)
  }, [text, value, onChange])

  return (
    <InputGroup className="max-w-sm">
      <InputGroupAddon>
        <IconSearch />
      </InputGroupAddon>
      <InputGroupInput
        type="search"
        placeholder="Search by title"
        aria-label="Search items"
        value={text}
        onChange={(event) => setText(event.target.value)}
      />
    </InputGroup>
  )
}
