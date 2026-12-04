import { Input } from "@/components/ui/input"
import { Textarea } from "@/components/ui/textarea"
import { FieldShell, fieldId } from "./field-shell"
import { MultiLanguage } from "./multi-language"
import type { FieldProps } from "./types"

const inputType: Record<string, string> = { email: "email", url: "url" }
const identifierKinds = new Set(["email", "url", "selector", "module"])

/** Text, email, URL, selector and module fields (single line); multi-language with tabs. */
export function TextField({ field, value, onChange, editable, path, ctx }: FieldProps) {
  const isIdentifier = identifierKinds.has(field.kind)
  return (
    <FieldShell field={field} path={path} error={ctx.errors[path]} editable={editable}>
      <MultiLanguage
        value={value}
        onChange={onChange}
        languages={field.multilanguage ? ctx.languages : []}
        id={fieldId(path)}
        render={(text, set, id, lang) => (
          <Input
            id={id}
            type={inputType[field.kind] ?? "text"}
            value={text}
            onChange={(event) => set(event.target.value)}
            disabled={!editable}
            maxLength={field.maxlength ?? undefined}
            placeholder={field.placeholder ?? undefined}
            autoCapitalize={isIdentifier ? "none" : undefined}
            spellCheck={isIdentifier ? false : undefined}
            lang={lang?.name === "default" ? undefined : lang?.name}
            aria-invalid={!!ctx.errors[path] || undefined}
          />
        )}
      />
    </FieldShell>
  )
}

/** Plain textarea (no HTML); multi-language with tabs. */
export function TextareaField({ field, value, onChange, editable, path, ctx }: FieldProps) {
  return (
    <FieldShell field={field} path={path} error={ctx.errors[path]} editable={editable}>
      <MultiLanguage
        value={value}
        onChange={onChange}
        languages={field.multilanguage ? ctx.languages : []}
        id={fieldId(path)}
        render={(text, set, id) => (
          <Textarea
            id={id}
            value={text}
            onChange={(event) => set(event.target.value)}
            disabled={!editable}
            rows={Number(field.rows) || 4}
            maxLength={field.maxlength ?? undefined}
            placeholder={field.placeholder ?? undefined}
            aria-invalid={!!ctx.errors[path] || undefined}
          />
        )}
      />
    </FieldShell>
  )
}
