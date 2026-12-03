import type { ComponentProps, ReactNode } from "react"
import { Controller, type Control, type FieldPath, type FieldValues } from "react-hook-form"

import { Checkbox } from "@/components/ui/checkbox"
import { Field, FieldContent, FieldDescription, FieldError, FieldLabel } from "@/components/ui/field"
import { Input } from "@/components/ui/input"
import { Select, SelectContent, SelectGroup, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select"
import { Switch } from "@/components/ui/switch"
import { Textarea } from "@/components/ui/textarea"

/**
 * Form fields for hand-built forms: React Hook Form `Controller` + shadcn `Field` with label,
 * description, required mark, error and the accessibility attributes, in one line each.
 *
 *   <FormInput control={form.control} name="title" label="Title" required />
 *
 * Validation lives in the form's zod schema (zodResolver); `required` only shows the mark.
 */

type BaseProps<T extends FieldValues> = {
  control: Control<T>
  name: FieldPath<T>
  label: ReactNode
  description?: ReactNode
  /** Shows the required mark; the zod schema enforces it */
  required?: boolean
  disabled?: boolean
  className?: string
}

const inputId = (name: string) => `form-${name.replace(/\W/g, "-")}`

function Label({ id, label, required }: { id: string; label: ReactNode; required?: boolean }) {
  return (
    <FieldLabel htmlFor={id}>
      {label}
      {required && (
        <span aria-hidden="true" className="text-destructive">
          *
        </span>
      )}
    </FieldLabel>
  )
}

export function FormInput<T extends FieldValues>({
  control,
  name,
  label,
  description,
  required,
  disabled,
  className,
  ...input
}: BaseProps<T> & Omit<ComponentProps<typeof Input>, "name" | "id" | "value" | "onChange" | "onBlur" | "defaultValue">) {
  const id = inputId(name)
  return (
    <Controller
      control={control}
      name={name}
      render={({ field, fieldState }) => (
        <Field data-invalid={fieldState.invalid} data-disabled={disabled || undefined} className={className}>
          <Label id={id} label={label} required={required} />
          <Input
            {...input}
            {...field}
            value={field.value ?? ""}
            id={id}
            required={required}
            disabled={disabled}
            aria-invalid={fieldState.invalid}
          />
          {description && <FieldDescription>{description}</FieldDescription>}
          <FieldError errors={[fieldState.error]} />
        </Field>
      )}
    />
  )
}

export function FormTextarea<T extends FieldValues>({
  control,
  name,
  label,
  description,
  required,
  disabled,
  className,
  ...textarea
}: BaseProps<T> & Omit<ComponentProps<typeof Textarea>, "name" | "id" | "value" | "onChange" | "onBlur" | "defaultValue">) {
  const id = inputId(name)
  return (
    <Controller
      control={control}
      name={name}
      render={({ field, fieldState }) => (
        <Field data-invalid={fieldState.invalid} data-disabled={disabled || undefined} className={className}>
          <Label id={id} label={label} required={required} />
          <Textarea
            rows={4}
            {...textarea}
            {...field}
            value={field.value ?? ""}
            id={id}
            required={required}
            disabled={disabled}
            aria-invalid={fieldState.invalid}
          />
          {description && <FieldDescription>{description}</FieldDescription>}
          <FieldError errors={[fieldState.error]} />
        </Field>
      )}
    />
  )
}

/** A choice from a short list. Values are strings; `null` (no choice) shows the placeholder. */
export function FormSelect<T extends FieldValues>({
  control,
  name,
  label,
  description,
  required,
  disabled,
  className,
  options,
  placeholder = "Choose…",
}: BaseProps<T> & { options: { value: string; label: string }[]; placeholder?: string }) {
  const id = inputId(name)
  const items = [{ value: null as string | null, label: placeholder }, ...options]
  return (
    <Controller
      control={control}
      name={name}
      render={({ field, fieldState }) => (
        <Field data-invalid={fieldState.invalid} data-disabled={disabled || undefined} className={className}>
          <Label id={id} label={label} required={required} />
          <Select
            items={items}
            value={field.value || null}
            onValueChange={(value) => field.onChange(value ?? "")}
            disabled={disabled}
          >
            <SelectTrigger id={id} className="w-full" aria-invalid={fieldState.invalid} onBlur={field.onBlur}>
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
          {description && <FieldDescription>{description}</FieldDescription>}
          <FieldError errors={[fieldState.error]} />
        </Field>
      )}
    />
  )
}

/** An on/off setting that takes effect when the form is saved */
export function FormSwitch<T extends FieldValues>({
  control,
  name,
  label,
  description,
  disabled,
  className,
}: Omit<BaseProps<T>, "required">) {
  const id = inputId(name)
  return (
    <Controller
      control={control}
      name={name}
      render={({ field, fieldState }) => (
        <Field
          orientation="horizontal"
          data-invalid={fieldState.invalid}
          data-disabled={disabled || undefined}
          className={className}
        >
          <FieldContent>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            {description && <FieldDescription>{description}</FieldDescription>}
            <FieldError errors={[fieldState.error]} />
          </FieldContent>
          <Switch
            id={id}
            checked={field.value === true}
            onCheckedChange={field.onChange}
            disabled={disabled}
            aria-invalid={fieldState.invalid}
          />
        </Field>
      )}
    />
  )
}

/** A yes/no statement the user confirms ("Send me a copy") */
export function FormCheckbox<T extends FieldValues>({
  control,
  name,
  label,
  description,
  required,
  disabled,
  className,
}: BaseProps<T>) {
  const id = inputId(name)
  return (
    <Controller
      control={control}
      name={name}
      render={({ field, fieldState }) => (
        <Field
          orientation="horizontal"
          data-invalid={fieldState.invalid}
          data-disabled={disabled || undefined}
          className={className}
        >
          <Checkbox
            id={id}
            checked={field.value === true}
            onCheckedChange={(checked) => field.onChange(checked === true)}
            disabled={disabled}
            aria-invalid={fieldState.invalid}
          />
          <FieldContent>
            <Label id={id} label={label} required={required} />
            {description && <FieldDescription>{description}</FieldDescription>}
            <FieldError errors={[fieldState.error]} />
          </FieldContent>
        </Field>
      )}
    />
  )
}
