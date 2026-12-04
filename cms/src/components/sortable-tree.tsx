import { useCallback, useEffect, useMemo, useRef, useState, type CSSProperties, type PointerEvent as ReactPointerEvent, type ReactNode } from "react"
import { IconGripVertical } from "@tabler/icons-react"

import { cn } from "@/lib/utils"

/**
 * A tree of pages (or any items with a parent) that can be rearranged by drag and drop:
 * drag a row by its handle above, below or into another row. Moves within the same parent
 * reorder; moves into another row change the parent. Following Modern Web Guidance:
 *
 * - Drag only by the handle (pointer capture, one pointer, primary button); the rest of the
 *   row keeps its links and text selection.
 * - The row is lifted and follows the pointer; a marker shows where it will land (a line
 *   between rows, or an outline around the row it would go into). Nothing moves until release.
 * - Escape cancels. The page scrolls when dragging near the top or bottom of the window.
 * - Keyboard and screen reader users get the same moves as menu actions (`ctx.move`: up,
 *   down, into the previous item, out of the parent), announced in a live region.
 *
 * The component computes the new order and calls `onMove(item, parentId, position, items)`
 * with the reordered list, so the caller can show it right away (optimistic) and save it
 * (JsonApi `PATCH { parent, position }`).
 */

export type TreeItem = { id: number; parentId: number; sort: number; title: string }

export type MoveActions = {
  up?: () => void
  down?: () => void
  /** Into the previous sibling, as its last child */
  indent?: () => void
  /** Out of the parent, right after it */
  outdent?: () => void
}

export type TreeRowContext = {
  depth: number
  /** The drag handle; put it first in the row */
  handle: ReactNode
  move: MoveActions
  hasChildren: boolean
}

type Zone = "before" | "after" | "inside"
type Drop = { target: number; zone: Zone; parentId: number; position: number }

const EDGE = 64 // px from the window edge where auto-scroll starts

export function SortableTree<T extends TreeItem>({
  items,
  rootId,
  label,
  canNest,
  canSort = true,
  onMove,
  renderRow,
  empty,
}: {
  items: T[]
  rootId: number
  /** Accessible name of the list ("Pages") */
  label: string
  /** Whether items may be dropped into this item */
  canNest: (item: T) => boolean
  /** False hides the handles and move actions (no sort access) */
  canSort?: boolean
  onMove: (item: T, parentId: number, position: number, next: T[]) => void
  renderRow: (item: T, ctx: TreeRowContext) => ReactNode
  empty?: ReactNode
}) {
  const listRef = useRef<HTMLOListElement>(null)
  const rowRefs = useRef(new Map<number, HTMLLIElement>())
  const [dragging, setDragging] = useState<number | null>(null)
  const [drop, setDrop] = useState<Drop | null>(null)
  const [marker, setMarker] = useState<CSSProperties | null>(null)
  const [announcement, setAnnouncement] = useState("")
  const drag = useRef<{ id: number; pointerId: number; startY: number; startScroll: number; lastY: number; frame: number } | null>(null)
  const dropRef = useRef<Drop | null>(null)

  // Children per parent, in order
  const children = useMemo(() => {
    const map = new Map<number, T[]>()
    for (const item of items) {
      const list = map.get(item.parentId) ?? []
      list.push(item)
      map.set(item.parentId, list)
    }
    for (const list of map.values()) list.sort((a, b) => a.sort - b.sort || a.id - b.id)
    return map
  }, [items])

  // Rows in display order with depth
  const rows = useMemo(() => {
    const out: { item: T; depth: number }[] = []
    const walk = (parent: number, depth: number) => {
      for (const item of children.get(parent) ?? []) {
        out.push({ item, depth })
        walk(item.id, depth + 1)
      }
    }
    walk(rootId, 0)
    return out
  }, [children, rootId])

  const byId = useMemo(() => new Map(items.map((i) => [i.id, i])), [items])

  /** The item and everything under it (can't be dropped into itself) */
  const subtree = useCallback(
    (id: number) => {
      const ids = new Set([id])
      const walk = (parent: number) => (children.get(parent) ?? []).forEach((c) => (ids.add(c.id), walk(c.id)))
      walk(id)
      return ids
    },
    [children]
  )

  const announce = (text: string) => {
    setAnnouncement("")
    setTimeout(() => setAnnouncement(text), 150)
  }

  /** Apply a move: the new list with parent and sort values renumbered */
  const commit = useCallback(
    (item: T, parentId: number, position: number) => {
      const siblings = (children.get(parentId) ?? []).filter((s) => s.id !== item.id)
      const clamped = Math.max(0, Math.min(siblings.length, position))
      if (item.parentId === parentId && (children.get(parentId) ?? []).indexOf(item) === clamped) return
      siblings.splice(clamped, 0, item)
      const sorts = new Map(siblings.map((s, i) => [s.id, i]))
      const next = items.map((i) => (i.id === item.id ? { ...i, parentId, sort: clamped } : sorts.has(i.id) ? { ...i, sort: sorts.get(i.id)! } : i))
      const parent = byId.get(parentId)
      announce(`${item.title} moved to position ${clamped + 1}${parent ? ` in ${parent.title}` : ""}.`)
      onMove(item, parentId, clamped, next)
    },
    [children, items, byId, onMove]
  )

  /** Drop spot under the pointer, from row layout (not event targets) */
  const findDrop = useCallback(
    (clientY: number): Drop | null => {
      const state = drag.current
      const list = listRef.current
      if (!state || !list) return null
      const dragged = byId.get(state.id)!
      const excluded = subtree(state.id)
      const y = clientY - list.getBoundingClientRect().top
      const candidates = rows.filter((r) => !excluded.has(r.item.id))
      if (!candidates.length) return null

      let row = candidates.find(({ item }) => {
        const el = rowRefs.current.get(item.id)
        return el && y < el.offsetTop + el.offsetHeight
      })
      let zone: Zone
      if (!row) {
        row = candidates[candidates.length - 1]
        zone = "after"
      } else {
        const el = rowRefs.current.get(row.item.id)!
        const rel = Math.max(0, Math.min(1, (y - el.offsetTop) / el.offsetHeight))
        const nest = canNest(row.item)
        zone = nest ? (rel < 0.3 ? "before" : rel > 0.7 ? "after" : "inside") : rel < 0.5 ? "before" : "after"
      }
      const target = row.item
      const kids = (children.get(target.id) ?? []).filter((c) => c.id !== dragged.id)
      let parentId: number
      let position: number
      if (zone === "inside") {
        parentId = target.id
        position = kids.length
      } else if (zone === "after" && kids.length && canNest(target)) {
        // Right below a row with children = their first place
        parentId = target.id
        position = 0
        zone = "inside"
      } else {
        parentId = target.parentId
        const siblings = (children.get(parentId) ?? []).filter((s) => s.id !== dragged.id)
        position = siblings.indexOf(target) + (zone === "after" ? 1 : 0)
      }
      // No marker for the item's own place
      const current = (children.get(dragged.parentId) ?? []).indexOf(dragged)
      if (parentId === dragged.parentId && position === current) return null
      return { target: target.id, zone, parentId, position }
    },
    [byId, children, rows, subtree, canNest]
  )

  const update = useCallback(
    (clientY: number) => {
      const state = drag.current
      if (!state) return
      state.lastY = clientY
      const el = rowRefs.current.get(state.id)
      if (el) el.style.translate = `0 ${clientY - state.startY + (window.scrollY - state.startScroll)}px`
      const next = findDrop(clientY)
      dropRef.current = next
      setDrop(next)
      // Marker: a line in the gap before/after the target row (the "inside" target is outlined)
      const target = next && next.zone !== "inside" ? rowRefs.current.get(next.target) : null
      if (next && target) {
        const depth = rows.find((r) => r.item.id === next.target)?.depth ?? 0
        setMarker({
          top: (next.zone === "before" ? target.offsetTop : target.offsetTop + target.offsetHeight) - 1,
          insetInlineStart: `${depth * 1.5 + 0.5}rem`,
        })
      } else {
        setMarker(null)
      }
    },
    [findDrop, rows]
  )

  const end = useCallback(
    (save: boolean) => {
      const state = drag.current
      if (!state) return
      cancelAnimationFrame(state.frame)
      const el = rowRefs.current.get(state.id)
      if (el) el.style.translate = ""
      document.documentElement.classList.remove("cursor-grabbing")
      const target = dropRef.current
      drag.current = null
      dropRef.current = null
      setDragging(null)
      setDrop(null)
      setMarker(null)
      if (save && target) commit(byId.get(state.id)!, target.parentId, target.position)
      else if (!save) announce("Move cancelled.")
    },
    [byId, commit]
  )

  // Pointer and key listeners while dragging
  useEffect(() => {
    if (dragging === null) return
    const onMove = (event: PointerEvent) => {
      if (event.pointerId === drag.current?.pointerId) update(event.clientY)
    }
    const onUp = (event: PointerEvent) => {
      if (event.pointerId === drag.current?.pointerId) end(event.type === "pointerup")
    }
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        event.preventDefault()
        end(false)
      }
    }
    // Scroll the window near its edges, faster the deeper the pointer is in the edge zone
    let last = performance.now()
    const tick = (now: number) => {
      const state = drag.current
      if (!state) return
      const dt = Math.min(50, now - last)
      last = now
      const y = state.lastY
      const speed = y < EDGE ? -(EDGE - y) : y > window.innerHeight - EDGE ? y - (window.innerHeight - EDGE) : 0
      if (speed) {
        window.scrollBy(0, (Math.max(-EDGE, Math.min(EDGE, speed)) * dt) / 40)
        update(y)
      }
      state.frame = requestAnimationFrame(tick)
    }
    if (drag.current) drag.current.frame = requestAnimationFrame(tick)
    document.addEventListener("pointermove", onMove)
    document.addEventListener("pointerup", onUp)
    document.addEventListener("pointercancel", onUp)
    document.addEventListener("keydown", onKey)
    return () => {
      document.removeEventListener("pointermove", onMove)
      document.removeEventListener("pointerup", onUp)
      document.removeEventListener("pointercancel", onUp)
      document.removeEventListener("keydown", onKey)
    }
  }, [dragging, update, end])

  function start(event: ReactPointerEvent<HTMLButtonElement>, item: T) {
    if (event.button !== 0 || drag.current) return
    event.preventDefault()
    event.currentTarget.setPointerCapture(event.pointerId)
    drag.current = { id: item.id, pointerId: event.pointerId, startY: event.clientY, startScroll: window.scrollY, lastY: event.clientY, frame: 0 }
    document.documentElement.classList.add("cursor-grabbing")
    setDragging(item.id)
  }

  function moveActions(item: T): MoveActions {
    if (!canSort) return {}
    const siblings = children.get(item.parentId) ?? []
    const index = siblings.indexOf(item)
    const prev = siblings[index - 1]
    const parent = byId.get(item.parentId)
    return {
      up: index > 0 ? () => commit(item, item.parentId, index - 1) : undefined,
      down: index < siblings.length - 1 ? () => commit(item, item.parentId, index + 1) : undefined,
      indent: prev && canNest(prev) ? () => commit(item, prev.id, (children.get(prev.id) ?? []).length) : undefined,
      outdent: parent ? () => commit(item, parent.parentId, (children.get(parent.parentId) ?? []).indexOf(parent) + 1) : undefined,
    }
  }

  if (!rows.length) return <>{empty}</>

  return (
    <>
      <ol ref={listRef} aria-label={label} className="relative overflow-hidden rounded-lg border bg-card">
        {rows.map(({ item, depth }) => {
          const isDragging = dragging === item.id
          const isTarget = drop?.zone === "inside" && drop.target === item.id
          const handle = canSort ? (
            <button
              type="button"
              aria-label={`Drag ${item.title} to move it`}
              title="Drag to move"
              onPointerDown={(event) => start(event, item)}
              className="flex size-6 shrink-0 cursor-grab touch-none items-center justify-center rounded text-muted-foreground select-none hover:bg-muted focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none"
            >
              <IconGripVertical className="size-4" aria-hidden="true" />
            </button>
          ) : null
          return (
            <li
              key={item.id}
              ref={(el) => {
                if (el) rowRefs.current.set(item.id, el)
                else rowRefs.current.delete(item.id)
              }}
              aria-level={depth + 1}
              className={cn(
                "relative border-b bg-card last:border-b-0",
                isDragging && "pointer-events-none z-10 scale-[1.01] rounded-md opacity-90 shadow-lg",
                isTarget && "bg-accent ring-2 ring-primary ring-inset"
              )}
              style={{ paddingInlineStart: `${depth * 1.5}rem` }}
            >
              {renderRow(item, { depth, handle, move: moveActions(item), hasChildren: (children.get(item.id) ?? []).length > 0 })}
            </li>
          )
        })}
        {marker && (
          <div aria-hidden="true" className="pointer-events-none absolute end-2 z-20 h-0.5 rounded-full bg-primary" style={marker}>
            <span className="absolute -top-1 -left-1 size-2.5 rounded-full border-2 border-primary bg-card" />
          </div>
        )}
      </ol>
      <p role="status" aria-live="polite" className="sr-only">
        {announcement}
      </p>
    </>
  )
}
