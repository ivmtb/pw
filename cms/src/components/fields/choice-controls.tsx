import { Checkbox } from "@/components/ui/checkbox"
import { Field, FieldLabel } from "@/components/ui/field"
import { RadioGroup, RadioGroupItem } from "@/components/ui/radio-group"
import { Select, SelectContent, SelectGroup, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select"

export type Choice = { id: number; label: string; raw: Record<string, unknown> }

/** Checkbox list for multiple choices */
export function ChoiceCheckboxes({
  id,
  choices,
  selected,
  disabled,
  onChange,
}: {
  id: string
  choices: Choice[]
  selected: number[]
  disabled: boolean
  onChange: (ids: number[]) => void
}) {
  if (!choices.length) return <p className="text-sm text-muted-foreground">Nothing to choose from yet.</p>
  return (
    <div data-slot="checkbox-group" className="flex flex-col gap-2">
      {choices.map((choice) => (
        <Field key={choice.id} orientation="horizontal">
          <Checkbox
            id={`${id}-${choice.id}`}
            checked={selected.includes(choice.id)}
            disabled={disabled}
            onCheckedChange={(checked) =>
              onChange(checked ? [...selected, choice.id] : selected.filter((v) => v !== choice.id))
            }
          />
          <FieldLabel htmlFor={`${id}-${choice.id}`} className="font-normal">
            {choice.label}
          </FieldLabel>
        </Field>
      ))}
    </div>
  )
}

/** Radio buttons for one choice */
export function ChoiceRadios({
  id,
  choices,
  selected,
  disabled,
  onChange,
}: {
  id: string
  choices: Choice[]
  selected: number | null
  disabled: boolean
  onChange: (id: number | null) => void
}) {
  return (
    <RadioGroup
      value={selected == null ? "" : String(selected)}
      disabled={disabled}
      onValueChange={(value) => onChange(value === "" ? null : Number(value))}
    >
      {choices.map((choice) => (
        <Field key={choice.id} orientation="horizontal">
          <RadioGroupItem id={`${id}-${choice.id}`} value={String(choice.id)} />
          <FieldLabel htmlFor={`${id}-${choice.id}`} className="font-normal">
            {choice.label}
          </FieldLabel>
        </Field>
      ))}
    </RadioGroup>
  )
}

/** Select for one choice, with an empty option */
export function ChoiceSelect({
  id,
  choices,
  selected,
  disabled,
  invalid,
  onChange,
}: {
  id: string
  choices: Choice[]
  selected: number | null
  disabled: boolean
  invalid: boolean
  onChange: (id: number | null) => void
}) {
  const items = [{ value: null as string | null, label: "Choose…" }, ...choices.map((c) => ({ value: String(c.id), label: c.label }))]
  return (
    <Select
      items={items}
      value={selected == null ? null : String(selected)}
      onValueChange={(value) => onChange(value == null ? null : Number(value))}
      disabled={disabled}
    >
      <SelectTrigger id={id} className="w-full" aria-invalid={invalid || undefined}>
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
  )
}

/** id of a JsonApi option/page value ({ id, … }), or null */
export const valueId = (v: unknown): number | null =>
  v && typeof v === "object" && "id" in v && typeof (v as { id: unknown }).id === "number" ? (v as { id: number }).id : null

export const valueIds = (v: unknown): number[] =>
  (Array.isArray(v) ? v : v == null ? [] : [v]).flatMap((item) => {
    const id = valueId(item)
    return id == null ? [] : [id]
  })
