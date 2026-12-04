import type { ReactNode } from "react"

import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs"
import type { FieldDescriptor, FieldSet } from "@/lib/pw"
import { FieldControl } from "./field-control"
import { isEditable, isVisible, matchesShowIf, ordered, widthStyle } from "./rules"
import type { FieldContext } from "./types"

type Node =
  | { type: "field"; field: FieldDescriptor }
  | { type: "fieldset"; field: FieldDescriptor; children: Node[] }
  | { type: "tabs"; tabs: { field: FieldDescriptor; children: Node[] }[] }

/**
 * Fields in template order → a tree: fieldsets (fieldsetOpen … {name}_END) and tabs
 * (consecutive tabOpen groups) hold their fields.
 */
function toTree(fields: FieldDescriptor[]): Node[] {
  const root: Node[] = []
  const stack: Node[][] = [root]
  for (const field of fields) {
    const level = stack[stack.length - 1]
    if (field.kind === "fieldsetClose") {
      if (stack.length > 1) stack.pop()
    } else if (field.kind === "tabOpen") {
      const last = level[level.length - 1]
      const tab = { field, children: [] as Node[] }
      if (last?.type === "tabs") last.tabs.push(tab)
      else level.push({ type: "tabs", tabs: [tab] })
      stack.push(tab.children)
    } else if (field.kind === "fieldsetOpen") {
      const node: Node = { type: "fieldset", field, children: [] }
      level.push(node)
      stack.push(node.children)
    } else {
      level.push({ type: "field", field })
    }
  }
  return root
}

/**
 * Renders a field set (a template, a repeater item, a FieldsetPage) with its layout: fields
 * side by side by column width, fieldsets as titled groups, tabs as tabs. Each field gets the
 * component for its kind (field-control.tsx). Hidden, not viewable and showIf-hidden fields
 * are left out.
 */
export function FieldList({
  set,
  values,
  onChange,
  editable,
  ctx,
  pathPrefix = "",
}: {
  set: FieldSet
  values: Record<string, unknown>
  onChange: (name: string, value: unknown, options?: { committed?: boolean }) => void
  /** Whether the container may be edited at all (a repeater the user can't edit) */
  editable: boolean
  ctx: FieldContext
  /** Error path prefix of this set ("gallery.0.") */
  pathPrefix?: string
}) {
  const tree = toTree(ordered(set).filter(isVisible))

  const render = (nodes: Node[]): ReactNode[] =>
    nodes.flatMap((node, index) => {
      if (node.type === "field") {
        const { field } = node
        if (!matchesShowIf(field.showIf, values)) return []
        return (
          <div key={field.name} className="w-full min-w-0 md:w-(--field-w)" style={widthStyle(field)}>
            <FieldControl
              field={field}
              value={values[field.name]}
              onChange={(value, options) => onChange(field.name, value, options)}
              editable={isEditable(field, editable)}
              path={pathPrefix + field.name}
              ctx={ctx}
            />
          </div>
        )
      }
      if (node.type === "fieldset") {
        if (!matchesShowIf(node.field.showIf, values)) return []
        const children = render(node.children)
        if (!children.length) return []
        return (
          <section key={node.field.name} aria-label={node.field.label || node.field.name} className="flex w-full flex-col gap-4 rounded-lg border p-4">
            <div className="flex flex-col gap-1">
              <h3 className="text-sm font-medium">{node.field.label || node.field.name}</h3>
              {node.field.description && <p className="text-sm text-muted-foreground">{node.field.description}</p>}
            </div>
            <div className="flex flex-wrap gap-x-4 gap-y-6">{children}</div>
          </section>
        )
      }
      const tabs = node.tabs
        .filter((tab) => matchesShowIf(tab.field.showIf, values))
        .map((tab) => ({ ...tab, content: render(tab.children) }))
        .filter((tab) => tab.content.length)
      if (!tabs.length) return []
      return (
        <Tabs key={`tabs-${index}`} defaultValue={tabs[0].field.name} className="w-full gap-4">
          <TabsList variant="line" className="w-full justify-start overflow-x-auto border-b">
            {tabs.map((tab) => (
              <TabsTrigger key={tab.field.name} value={tab.field.name}>
                {tab.field.label || tab.field.name}
              </TabsTrigger>
            ))}
          </TabsList>
          {tabs.map((tab) => (
            <TabsContent key={tab.field.name} value={tab.field.name} className="flex flex-wrap gap-x-4 gap-y-6">
              {tab.content}
            </TabsContent>
          ))}
        </Tabs>
      )
    })

  const content = render(tree)
  if (!content.length) return <p className="text-sm text-muted-foreground">There are no fields you can see here.</p>
  return <div className="flex flex-wrap gap-x-4 gap-y-6">{content}</div>
}
