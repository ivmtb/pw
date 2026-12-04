import { createContext, use, useState, type ReactNode } from "react"
import { createPortal } from "react-dom"

/**
 * Page actions in the top bar, on the right (opposite the breadcrumb).
 *
 * AppHeader renders the slot; a route puts its actions there with <HeaderActions>, and they
 * go away when the route unmounts. Use it for tools that should stay reachable while the page
 * scrolls (activity, print, export); the page's own primary actions stay in PageHeader.
 *
 *   <HeaderActions>
 *     <ActivityDrawer pageId={page.id} />
 *   </HeaderActions>
 *
 * Buttons there use `size="sm"` and `variant="ghost"` like the sidebar toggle; hide the label
 * below `sm` (keep an `aria-label`) so the breadcrumb still fits on phones.
 */

const SlotContext = createContext<{ target: HTMLElement | null; setTarget: (el: HTMLElement | null) => void } | null>(null)

export function HeaderActionsProvider({ children }: { children: ReactNode }) {
  const [target, setTarget] = useState<HTMLElement | null>(null)
  return <SlotContext value={{ target, setTarget }}>{children}</SlotContext>
}

/** Where the actions appear; rendered once by AppHeader. */
export function HeaderActionsSlot() {
  const slot = use(SlotContext)
  return <div ref={slot?.setTarget} className="ml-auto flex shrink-0 items-center gap-1" />
}

/** Renders its children in the top bar while the calling route is shown. */
export function HeaderActions({ children }: { children: ReactNode }) {
  const slot = use(SlotContext)
  return slot?.target ? createPortal(children, slot.target) : null
}
