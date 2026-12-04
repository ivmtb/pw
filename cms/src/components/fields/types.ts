import type { FieldDescriptor, Language, PageTarget } from "@/lib/pw"

/**
 * What every field component gets. Values are JsonApi's own format (as read with
 * `?translations=1`), so a value read from Core can be sent back; `toWriteValue()` in rules.ts
 * trims it to what a write needs.
 */
export type FieldContext = {
  /**
   * The page that holds the value: the edited page, a repeater item or a FieldsetPage. Files
   * upload there. null while it doesn't exist yet (create form, new repeater item).
   */
  pageId: number | null
  /** The edited page, or template + parent of a new one: for page reference choices */
  target: PageTarget
  /** Languages the website edits (default first), for multi-language fields */
  languages: Language[]
  /** Core's 422 messages, keyed by path ("title", "gallery.0.caption") */
  errors: Record<string, string>
}

export type FieldProps = {
  field: FieldDescriptor
  value: unknown
  /**
   * New value. `committed`: already saved in Core (file uploads and removals), so the editor
   * doesn't count it as an unsaved change.
   */
  onChange: (value: unknown, options?: { committed?: boolean }) => void
  editable: boolean
  /** Error path of this value ("gallery.0.caption"), also used to build unique ids */
  path: string
  ctx: FieldContext
}
