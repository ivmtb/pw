import { useQuery } from "@tanstack/react-query"
import { Controller, type Control } from "react-hook-form"

import { Checkbox } from "@/components/ui/checkbox"
import { Field, FieldContent, FieldDescription, FieldError, FieldLabel, FieldLegend, FieldSet } from "@/components/ui/field"
import { Input } from "@/components/ui/input"
import { Select, SelectContent, SelectGroup, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select"
import { Textarea } from "@/components/ui/textarea"
import { pw, type FieldDescriptor, type PageTarget } from "@/lib/pw"
import type { FormValues } from "./field-rules"

type Option = { value: string; label: string }

/** Choices for options and page reference fields */
function useChoices(field: FieldDescriptor, target: PageTarget, enabled: boolean): Option[] {
  const fromSchema = field.kind === "options" && field.options?.length
  const { data } = useQuery({
    queryKey: ["pw", "field-options", field.name, target],
    queryFn: () => pw.fieldOptions(field.name, target),
    enabled: enabled && !fromSchema,
    staleTime: 5 * 60 * 1000,
  })
  if (fromSchema) return field.options!.map((o) => ({ value: String(o.id), label: o.title }))
  return (data?.items ?? []).map((o) => ({ value: String(o.id), label: o.title || o.value || String(o.id) }))
}

function RequiredMark({ field }: { field: FieldDescriptor }) {
  return field.required ? (
    <span aria-hidden="true" className="text-destructive">
      *
    </span>
  ) : null
}

/** One editable (or read-only) form control for a ProcessWire field, by its JsonApi kind. */
export function PageFieldControl({
  field,
  control,
  target,
  editable,
}: {
  field: FieldDescriptor
  control: Control<FormValues>
  /** The page being edited, or template + parent of a new page (for page reference choices) */
  target: PageTarget
  editable: boolean
}) {
  const id = `field-${field.name}`
  const label = field.label || field.name
  const isChoice = field.kind === "options" || field.kind === "page"
  const choices = useChoices(field, target, isChoice)

  return (
    <Controller
      name={field.name}
      control={control}
      render={({ field: input, fieldState }) => {
        const invalid = fieldState.invalid
        const help = (
          <>
            {field.notes && <FieldDescription>{field.notes}</FieldDescription>}
            <FieldError errors={[fieldState.error]} />
          </>
        )

        if (field.kind === "checkbox") {
          return (
            <Field orientation="horizontal" data-invalid={invalid} data-disabled={!editable || undefined}>
              <Checkbox
                id={id}
                checked={input.value === true}
                onCheckedChange={(checked) => input.onChange(checked === true)}
                disabled={!editable}
                aria-invalid={invalid}
              />
              <FieldContent>
                <FieldLabel htmlFor={id}>
                  {label}
                  <RequiredMark field={field} />
                </FieldLabel>
                {field.description && <FieldDescription>{field.description}</FieldDescription>}
                {help}
              </FieldContent>
            </Field>
          )
        }

        if (isChoice && field.multiple) {
          const selected = (input.value as string[]) ?? []
          return (
            <FieldSet data-invalid={invalid} data-disabled={!editable || undefined}>
              <FieldLegend variant="label">
                {label}
                <RequiredMark field={field} />
              </FieldLegend>
              {field.description && <FieldDescription>{field.description}</FieldDescription>}
              <div className="flex flex-col gap-2">
                {choices.map((choice) => (
                  <Field key={choice.value} orientation="horizontal">
                    <Checkbox
                      id={`${id}-${choice.value}`}
                      checked={selected.includes(choice.value)}
                      disabled={!editable}
                      onCheckedChange={(checked) =>
                        input.onChange(checked ? [...selected, choice.value] : selected.filter((v) => v !== choice.value))
                      }
                    />
                    <FieldLabel htmlFor={`${id}-${choice.value}`} className="font-normal">
                      {choice.label}
                    </FieldLabel>
                  </Field>
                ))}
                {!choices.length && <p className="text-sm text-muted-foreground">Nothing to choose from yet.</p>}
              </div>
              {help}
            </FieldSet>
          )
        }

        const header = (
          <>
            <FieldLabel htmlFor={id}>
              {label}
              <RequiredMark field={field} />
            </FieldLabel>
            {field.description && <FieldDescription>{field.description}</FieldDescription>}
          </>
        )

        if (isChoice) {
          const items = [{ value: null as string | null, label: "Choose…" }, ...choices]
          return (
            <Field data-invalid={invalid} data-disabled={!editable || undefined}>
              {header}
              <Select
                items={items}
                value={(input.value as string) || null}
                onValueChange={(value) => input.onChange(value ?? "")}
                disabled={!editable}
              >
                <SelectTrigger id={id} className="w-full" aria-invalid={invalid} onBlur={input.onBlur}>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    {items.map((item) => (
                      <SelectItem key={item.value ?? "none"} value={item.value}>
                        {item.label}
                      </SelectItem>
                    ))}
                  </SelectGroup>
                </SelectContent>
              </Select>
              {help}
            </Field>
          )
        }

        const common = {
          id,
          name: input.name,
          value: input.value as string,
          onChange: input.onChange,
          onBlur: input.onBlur,
          ref: input.ref,
          disabled: !editable,
          required: !!field.required,
          placeholder: field.placeholder ?? undefined,
          "aria-invalid": invalid,
        }

        if (field.kind === "textarea" || field.kind === "richtext") {
          return (
            <Field data-invalid={invalid} data-disabled={!editable || undefined}>
              {header}
              <Textarea {...common} rows={field.kind === "richtext" ? 8 : 4} maxLength={field.maxlength ?? undefined} />
              {field.kind === "richtext" && <FieldDescription>HTML is kept as written.</FieldDescription>}
              {help}
            </Field>
          )
        }

        const typeByKind: Record<string, string> = {
          email: "email",
          url: "url",
          datetime: "datetime-local",
          integer: "text",
          float: "text",
          decimal: "text",
        }
        const isNumber = ["integer", "float", "decimal"].includes(field.kind)
        const isIdentifier = ["email", "url", "selector"].includes(field.kind)

        return (
          <Field data-invalid={invalid} data-disabled={!editable || undefined}>
            {header}
            <Input
              {...common}
              type={typeByKind[field.kind] ?? "text"}
              inputMode={field.kind === "integer" ? "numeric" : isNumber ? "decimal" : undefined}
              maxLength={field.maxlength ?? undefined}
              autoCapitalize={isIdentifier ? "none" : undefined}
              spellCheck={isIdentifier ? false : undefined}
              className={isNumber ? "tabular-nums" : undefined}
            />
            {help}
          </Field>
        )
      }}
    />
  )
}
