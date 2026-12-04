import { Badge } from "@/components/ui/badge"
import { formatDateTime } from "@/lib/format"
import { FieldShell } from "./field-shell"
import type { FieldProps } from "./types"

type Obj = Record<string, unknown>

/** PageTable: its pages, read-only (JsonApi doesn't write PageTable fields). */
export function PageTableField({ field, value, path, ctx }: FieldProps) {
  const items = (Array.isArray(value) ? value : []) as Obj[]
  return (
    <FieldShell field={field} path={path} error={ctx.errors[path]} editable={false} group>
      {items.length ? (
        <ul className="flex flex-col divide-y rounded-lg border">
          {items.map((item) => (
            <li key={String(item.id)} className="flex items-center justify-between gap-2 px-3 py-2 text-sm">
              <span className="truncate">{String(item.title ?? item.name ?? item.id)}</span>
              {item.published === false && <Badge variant="outline">Unpublished</Badge>}
            </li>
          ))}
        </ul>
      ) : (
        <p className="text-sm text-muted-foreground">No items.</p>
      )}
    </FieldShell>
  )
}

/** Comments: approved comments, read-only. */
export function CommentsField({ field, value, path, ctx }: FieldProps) {
  const items = (Array.isArray(value) ? value : []) as Obj[]
  return (
    <FieldShell field={field} path={path} error={ctx.errors[path]} editable={false} group>
      {items.length ? (
        <ul className="flex flex-col gap-3">
          {items.map((c) => (
            <li key={String(c.id)} className="flex flex-col gap-1 rounded-lg border p-3 text-sm">
              <span className="font-medium">
                {String(c.cite ?? "")}
                <span className="ml-2 text-xs font-normal text-muted-foreground">{typeof c.created === "string" ? formatDateTime(c.created) : ""}</span>
              </span>
              <p className="whitespace-pre-line text-muted-foreground">{String(c.text ?? "")}</p>
            </li>
          ))}
        </ul>
      ) : (
        <p className="text-sm text-muted-foreground">No comments.</p>
      )}
    </FieldShell>
  )
}

/** Any other kind (a third-party fieldtype JsonApi converts generically): shown, not edited. */
export function UnknownField({ field, value, path, ctx }: FieldProps) {
  const text = value == null || value === "" ? "Empty" : typeof value === "string" ? value : JSON.stringify(value, null, 2)
  return (
    <FieldShell field={field} path={path} error={ctx.errors[path]} editable={false}>
      <pre className="max-h-48 overflow-auto rounded-md border bg-muted/40 p-3 text-xs whitespace-pre-wrap">{text}</pre>
      <p className="text-xs text-muted-foreground">This field can't be edited in the CMS.</p>
    </FieldShell>
  )
}
