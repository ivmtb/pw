import type { ReactNode } from "react"
import {
  createColumnHelper,
  rowSortingFeature,
  tableFeatures,
  type ReactTable,
  type RowData,
  type SortingState,
} from "@tanstack/react-table"
import { IconArrowDown, IconArrowUp, IconArrowsSort } from "@tabler/icons-react"

import { Button } from "@/components/ui/button"
import { Skeleton } from "@/components/ui/skeleton"
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table"

/**
 * Shared TanStack Table (v9) setup for Office data grids.
 *
 * Lists are server-side: Core (JsonApi) sorts and pages, the URL holds the state, and the
 * table only renders. Use `dataTableFeatures` and `columnHelper<T>()` for every grid, and set
 * `manualSorting: true` with `state.sorting` from the URL (see routes/_app/items.tsx).
 */
export const dataTableFeatures = tableFeatures({ rowSortingFeature })
export type DataTableFeatures = typeof dataTableFeatures

export const columnHelper = <TData extends RowData>() => createColumnHelper<DataTableFeatures, TData>()

/** `-created` (JsonApi sort) ↔ `[{ id: "created", desc: true }]` (table sorting state) */
export const sortToState = (sort: string): SortingState =>
  sort ? [{ id: sort.replace(/^-/, ""), desc: sort.startsWith("-") }] : []

export const stateToSort = (state: SortingState) => (state[0] ? (state[0].desc ? "-" : "") + state[0].id : "")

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
            <TableRow key={row.id}>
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
