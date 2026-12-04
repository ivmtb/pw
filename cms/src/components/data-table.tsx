import { useState, type ReactNode } from "react"
import {
  createColumnHelper,
  rowSelectionFeature,
  rowSortingFeature,
  tableFeatures,
  type ReactTable,
  type RowData,
  type RowSelectionState,
  type SortingState,
} from "@tanstack/react-table"
import { IconArrowDown, IconArrowUp, IconArrowsSort } from "@tabler/icons-react"

import { Button } from "@/components/ui/button"
import { Checkbox } from "@/components/ui/checkbox"
import { Skeleton } from "@/components/ui/skeleton"
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table"

/**
 * Shared TanStack Table (v9) setup for Office data grids.
 *
 * Lists are server-side: Core (JsonApi) sorts and pages, the URL holds the state, and the
 * table only renders. Use `dataTableFeatures` and `columnHelper<T>()` for every grid, and set
 * `manualSorting: true` with `state.sorting` from the URL (see routes/_app/items/index.tsx).
 *
 * Row selection is opt-in per grid: add `selectColumn<T>()` as the first column, own the
 * state with `useRowSelection()` and render `<BulkActionBar>` (components/bulk-actions.tsx).
 */
export const dataTableFeatures = tableFeatures({ rowSortingFeature, rowSelectionFeature })
export type DataTableFeatures = typeof dataTableFeatures

export const columnHelper = <TData extends RowData>() => createColumnHelper<DataTableFeatures, TData>()

/** `-created` (JsonApi sort) ↔ `[{ id: "created", desc: true }]` (table sorting state) */
export const sortToState = (sort: string): SortingState =>
  sort ? [{ id: sort.replace(/^-/, ""), desc: sort.startsWith("-") }] : []

export const stateToSort = (state: SortingState) => (state[0] ? (state[0].desc ? "-" : "") + state[0].id : "")

/**
 * Checkbox column for row selection: a "select all on this page" checkbox in the header and
 * one per row. Rows that `enableRowSelection` rejects get a disabled checkbox.
 */
export function selectColumn<TData extends RowData>() {
  return columnHelper<TData>().display({
    id: "select",
    header: ({ table }) => (
      <div className="flex items-center">
        <Checkbox
          aria-label="Select all rows on this page"
          checked={table.getIsAllPageRowsSelected()}
          indeterminate={table.getIsSomePageRowsSelected()}
          disabled={!table.getRowModel().rows.some((row) => row.getCanSelect())}
          onCheckedChange={(checked) => table.toggleAllPageRowsSelected(checked)}
        />
      </div>
    ),
    cell: ({ row }) => (
      <div className="flex items-center">
        <Checkbox
          aria-label="Select row"
          checked={row.getIsSelected()}
          disabled={!row.getCanSelect()}
          // Through the toggle handler, so shift-click selects the range from the last clicked row
          onCheckedChange={(checked, details) =>
            row.getToggleSelectedHandler()({ target: { checked }, shiftKey: "shiftKey" in details.event && details.event.shiftKey })
          }
        />
      </div>
    ),
  })
}

/**
 * Selection state for a grid, cleared whenever `resetKey` changes (pass the list's URL search,
 * so changing page, search or sort starts a new selection). In `useTable`:
 * `const { rowSelection, ...selectionOptions } = useRowSelection(search)`, then
 * `state: { sorting, rowSelection }, ...selectionOptions`. Shift-click selects a range.
 */
export function useRowSelection(resetKey: unknown) {
  const key = JSON.stringify(resetKey)
  const [rowSelection, setRowSelection] = useState<RowSelectionState>({})
  const [currentKey, setCurrentKey] = useState(key)

  if (key !== currentKey) {
    setCurrentKey(key)
    setRowSelection({})
  }

  return {
    rowSelection,
    onRowSelectionChange: setRowSelection,
    isRowRangeSelectionEvent: (event: unknown) => (event as { shiftKey?: boolean }).shiftKey === true,
  }
}

export function DataTable<TData extends RowData>({
  table,
  isLoading,
  empty,
}: {
  table: ReactTable<DataTableFeatures, TData>
  isLoading?: boolean
  /** Shown when there are no rows (use the `Empty` component) */
  empty?: ReactNode
}) {
  const rows = table.getRowModel().rows
  const columnCount = table.getAllLeafColumns().length

  return (
    <Table>
      <TableHeader>
        {table.getHeaderGroups().map((group) => (
          <TableRow key={group.id}>
            {group.headers.map((header) => {
              const sorted = header.column.getIsSorted()
              const SortIcon = sorted === "asc" ? IconArrowUp : sorted === "desc" ? IconArrowDown : IconArrowsSort
              return (
                <TableHead
                  key={header.id}
                  className={header.column.id === "select" ? "w-px" : undefined}
                  aria-sort={sorted === "asc" ? "ascending" : sorted === "desc" ? "descending" : undefined}
                >
                  {header.isPlaceholder ? null : header.column.getCanSort() ? (
                    <Button
                      variant="ghost"
                      size="sm"
                      className="-ml-2"
                      onClick={header.column.getToggleSortingHandler()}
                    >
                      <table.FlexRender header={header} />
                      <SortIcon
                        data-icon="inline-end"
                        className={sorted ? undefined : "opacity-40"}
                      />
                    </Button>
                  ) : (
                    <table.FlexRender header={header} />
                  )}
                </TableHead>
              )
            })}
          </TableRow>
        ))}
      </TableHeader>
      <TableBody>
        {isLoading && !rows.length ? (
          Array.from({ length: 5 }, (_, i) => (
            <TableRow key={i}>
              <TableCell colSpan={columnCount}>
                <Skeleton className="h-5 w-full" />
              </TableCell>
            </TableRow>
          ))
        ) : rows.length ? (
          rows.map((row) => (
            <TableRow key={row.id} data-state={row.getIsSelected() ? "selected" : undefined}>
              {row.getAllCells().map((cell) => (
                <TableCell key={cell.id}>
                  <table.FlexRender cell={cell} />
                </TableCell>
              ))}
            </TableRow>
          ))
        ) : (
          <TableRow>
            <TableCell colSpan={columnCount}>{empty}</TableCell>
          </TableRow>
        )}
      </TableBody>
    </Table>
  )
}
