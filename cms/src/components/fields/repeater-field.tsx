import { useState } from "react"
import { IconArrowDown, IconArrowUp, IconChevronRight, IconPlus, IconTrash } from "@tabler/icons-react"

import { Button } from "@/components/ui/button"
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from "@/components/ui/collapsible"
import { FieldList } from "./field-list"
import { FieldShell } from "./field-shell"
import { emptyValue, isVisible, ordered, subFields } from "./rules"
import type { FieldProps } from "./types"

type Item = { id?: number; depth?: number; fields: Record<string, unknown>; key: string }
type Obj = Record<string, unknown>

let counter = 0
const newKey = () => `new-${++counter}`

/** Text shown in an item's header: its first non-empty text value */
function summary(item: Item, names: string[]): string {
  for (const name of names) {
    const v = item.fields[name]
    if (typeof v === "string" && v.trim()) return v.replace(/<[^>]+>/g, " ").trim()
    if (v && typeof v === "object" && !Array.isArray(v)) {
      const first = Object.values(v as Obj).find((t) => typeof t === "string" && t.trim())
      if (typeof first === "string") return first.replace(/<[^>]+>/g, " ").trim()
      if (typeof (v as Obj).title === "string") return (v as Obj).title as string
    }
  }
  return ""
}

/**
 * Repeater field: a list of items, each a card with the repeater's fields (any kind, nested
 * repeaters included). Add, remove and reorder; the whole list is saved with the form
 * (JsonApi: `{ id, fields }` updates an item, `{ fields }` adds one, left-out items are
 * removed). Files in an item can be added once the item is saved.
 */
export function RepeaterField({ field, value, onChange, editable, path, ctx }: FieldProps) {
  const set = subFields(field)
  const textNames = ordered(set)
    .filter((f) => isVisible(f) && ["text", "textarea", "richtext", "page", "options"].includes(f.kind))
    .map((f) => f.name)
  const raw = (Array.isArray(value) ? value : []) as Obj[]
  // Stable keys for React, kept on the item objects (stripped when written)
  const items: Item[] = raw.map((item) => ({
    id: typeof item.id === "number" ? item.id : undefined,
    depth: typeof item.depth === "number" ? item.depth : undefined,
    fields: (item.fields as Obj) ?? {},
    key: typeof item.key === "string" ? item.key : typeof item.id === "number" ? String(item.id) : newKey(),
  }))
  const [open, setOpen] = useState<Record<string, boolean>>({})

  const max = field.maxItems || 0
  const min = field.minItems || 0
  const languages = ctx.languages.map((l) => l.name)

  const update = (next: Item[], options?: { committed?: boolean }) => onChange(next, options)
  const setItemField = (index: number, name: string, v: unknown, options?: { committed?: boolean }) =>
    update(
      items.map((item, i) => (i === index ? { ...item, fields: { ...item.fields, [name]: v } } : item)),
      options
    )
  const move = (index: number, by: number) => {
    const next = [...items]
    const [item] = next.splice(index, 1)
    next.splice(index + by, 0, item)
    update(next)
  }
  const add = () => {
    const fields = Object.fromEntries(ordered(set).filter((f) => isVisible(f)).map((f) => [f.name, emptyValue(f, languages)]))
    const item: Item = { fields, key: newKey() }
    setOpen((o) => ({ ...o, [item.key]: true }))
    update([...items, item])
  }

  return (
    <FieldShell field={field} path={path} error={ctx.errors[path]} editable={editable} group>
      <div className="flex flex-col gap-2">
        {items.map((item, index) => {
          const isOpen = open[item.key] ?? items.length === 1
          const title = summary(item, textNames) || `${field.label || field.name} ${index + 1}`
          return (
            <Collapsible
              key={item.key}
              open={isOpen}
              onOpenChange={(next) => setOpen((o) => ({ ...o, [item.key]: next }))}
              className="rounded-lg border bg-card"
            >
              <div className="flex items-center gap-1 p-1 pl-2">
                <CollapsibleTrigger
                  render={<Button type="button" variant="ghost" size="sm" className="min-w-0 flex-1 justify-start" />}
                >
                  <IconChevronRight data-icon="inline-start" className={isOpen ? "rotate-90 transition-transform" : "transition-transform"} />
                  <span className="truncate">{title}</span>
                  {item.id === undefined && <span className="text-xs text-muted-foreground">(new)</span>}
                </CollapsibleTrigger>
                {editable && (
                  <>
                    <Button type="button" variant="ghost" size="icon-sm" aria-label={`Move ${title} up`} disabled={index === 0} onClick={() => move(index, -1)}>
                      <IconArrowUp />
                    </Button>
                    <Button
                      type="button"
                      variant="ghost"
                      size="icon-sm"
                      aria-label={`Move ${title} down`}
                      disabled={index === items.length - 1}
                      onClick={() => move(index, 1)}
                    >
                      <IconArrowDown />
                    </Button>
                    <Button
                      type="button"
                      variant="ghost"
                      size="icon-sm"
                      aria-label={`Remove ${title}`}
                      disabled={items.length <= min}
                      onClick={() => update(items.filter((_, i) => i !== index))}
                    >
                      <IconTrash />
                    </Button>
                  </>
                )}
              </div>
              <CollapsibleContent className="border-t p-4">
                <FieldList
                  set={set}
                  values={item.fields}
                  onChange={(name, v, options) => setItemField(index, name, v, options)}
                  editable={editable}
                  ctx={{ ...ctx, pageId: item.id ?? null }}
                  pathPrefix={`${path}.${index}.`}
                />
              </CollapsibleContent>
            </Collapsible>
          )
        })}
        {!items.length && <p className="text-sm text-muted-foreground">No items yet.</p>}
        {editable && (!max || items.length < max) && (
          <Button type="button" variant="outline" size="sm" className="self-start" onClick={add}>
            <IconPlus data-icon="inline-start" />
            Add item
          </Button>
        )}
      </div>
    </FieldShell>
  )
}
