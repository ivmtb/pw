import { useState, type ComponentType } from "react"
import { useQueryClient, type QueryKey } from "@tanstack/react-query"
import type { ReactTable, RowData } from "@tanstack/react-table"
import { IconX } from "@tabler/icons-react"

import type { DataTableFeatures } from "@/components/data-table"
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from "@/components/ui/alert-dialog"
import { Button } from "@/components/ui/button"
import { Separator } from "@/components/ui/separator"
import { Spinner } from "@/components/ui/spinner"
import { toast } from "@/components/ui/toast"
import { ApiError } from "@/lib/api"

/**
 * Bulk actions for data grids: select rows with `selectColumn()` (components/data-table.tsx),
 * then run an action on all of them from a bar fixed at the bottom center of the screen.
 *
 * Optional per grid. A feature defines its actions (`BulkAction<Row>[]`) in its own folder;
 * the route adds the select column and renders `<BulkActionBar>`. Grids without actions
 * don't add either.
 */

export type BulkResult<TData> = { succeeded: number; failed: TData[]; error?: unknown }

export type BulkAction<TData> = {
  /** Button label, an action verb: "Publish", "Delete" */
  label: string
  icon?: ComponentType
  variant?: "default" | "destructive"
  /**
   * The selected rows this action works on (e.g. the ones the user may publish). Others are
   * skipped; the button shows how many apply and is disabled when none do. Default: all.
   */
  appliesTo?: (row: TData) => boolean
  /** Ask first (destructive or hard-to-undo actions). Receives the number of rows it applies to. */
  confirm?: (count: number) => { title: string; description?: string; action: string }
  /** Runs the action. Per-record calls: `runEach(rows, fn)`; a Core bulk endpoint: one call. */
  run: (rows: TData[]) => Promise<BulkResult<TData>>
  /** Toast after success ("3 items published") */
  success: (count: number) => string
  /** Toast title when some or all rows failed ("Couldn't publish 2 items") */
  failure: (count: number) => string
}

/**
 * Calls `fn` for every row, a few at a time, and reports which rows failed instead of
 * stopping at the first error. Core checks access for every record, as for single actions.
 */
export async function runEach<TData>(
  rows: TData[],
  fn: (row: TData) => Promise<unknown>,
  concurrency = 4
): Promise<BulkResult<TData>> {
  const failed: TData[] = []
  let error: unknown
  let next = 0

  const worker = async () => {
    while (next < rows.length) {
      const row = rows[next++]
      try {
        await fn(row)
      } catch (e) {
        failed.push(row)
        error ??= e
      }
    }
  }

  await Promise.all(Array.from({ length: Math.min(concurrency, rows.length) }, worker))
  return { succeeded: rows.length - failed.length, failed, error }
}

export function BulkActionBar<TData extends RowData>({
  table,
  actions,
  invalidates = [],
}: {
  table: ReactTable<DataTableFeatures, TData>
  actions: BulkAction<TData>[]
  /** Query keys refreshed after an action ran (the feature's root key) */
  invalidates?: QueryKey[]
}) {
  const queryClient = useQueryClient()
  const [running, setRunning] = useState<BulkAction<TData> | null>(null)
  const [confirming, setConfirming] = useState<BulkAction<TData> | null>(null)

  const selected = table.getSelectedRowModel().rows
  if (!selected.length || !actions.length) return null

  const targets = (action: BulkAction<TData>) =>
    selected.filter((row) => !action.appliesTo || action.appliesTo(row.original))

  async function run(action: BulkAction<TData>) {
    const rows = targets(action)
    if (!rows.length) return
    setRunning(action)
    try {
      const result = await action.run(rows.map((row) => row.original))
      await Promise.all(invalidates.map((queryKey) => queryClient.invalidateQueries({ queryKey })))

      // Keep the rows that failed selected, so they can be retried
      const failed = new Set(result.failed)
      table.setRowSelection(Object.fromEntries(rows.filter((row) => failed.has(row.original)).map((row) => [row.id, true])))

      if (result.failed.length) {
        toast.add({
          title: action.failure(result.failed.length),
          description:
            (result.succeeded ? `${action.success(result.succeeded)}. ` : "") +
            (result.error instanceof ApiError ? result.error.message : "Check your connection and try again."),
          type: "error",
        })
      } else {
        toast.add({ title: action.success(result.succeeded), type: "success" })
      }
    } finally {
      setRunning(null)
      setConfirming(null)
    }
  }

  const confirmText = confirming?.confirm?.(targets(confirming).length)

  return (
    <>
      {/* Keeps the end of the page (pagination) scrollable above the bar */}
      <div aria-hidden className="h-16" />

      <div
        role="toolbar"
        aria-label="Bulk actions"
        className="fixed bottom-[max(1rem,env(safe-area-inset-bottom))] left-1/2 z-40 flex max-w-[calc(100vw-2rem)] -translate-x-1/2 items-center gap-1 rounded-lg border bg-popover p-1.5 text-popover-foreground shadow-lg animate-in fade-in-0 slide-in-from-bottom-4"
      >
        <span aria-live="polite" className="px-2 text-sm whitespace-nowrap tabular-nums">
          {selected.length} selected
        </span>
        <Button
          variant="ghost"
          size="icon-sm"
          aria-label="Clear selection"
          disabled={!!running}
          onClick={() => table.setRowSelection({})}
        >
          <IconX />
        </Button>
        <Separator orientation="vertical" className="mx-1 h-5" />
        {actions.map((action) => {
          const count = targets(action).length
          const Icon = action.icon
          return (
            <Button
              key={action.label}
              variant={action.variant === "destructive" ? "destructive" : "ghost"}
              size="sm"
              disabled={!count || !!running}
              onClick={() => (action.confirm ? setConfirming(action) : run(action))}
            >
              {running === action && !confirming ? (
                <Spinner data-icon="inline-start" />
              ) : (
                Icon && <Icon data-icon="inline-start" />
              )}
              {action.label}
              {count > 0 && count !== selected.length && (
                <span className="text-muted-foreground tabular-nums">{count}</span>
              )}
            </Button>
          )
        })}
      </div>

      <AlertDialog open={!!confirming} onOpenChange={(open) => !open && !running && setConfirming(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{confirmText?.title}</AlertDialogTitle>
            {confirmText?.description && <AlertDialogDescription>{confirmText.description}</AlertDialogDescription>}
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={!!running}>Cancel</AlertDialogCancel>
            <AlertDialogAction
              variant={confirming?.variant === "destructive" ? "destructive" : "default"}
              disabled={!!running}
              onClick={() => confirming && run(confirming)}
            >
              {running && <Spinner data-icon="inline-start" />}
              {confirmText?.action}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  )
}
