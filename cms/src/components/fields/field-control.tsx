import type { ComponentType } from "react"

import { CheckboxField, ToggleField } from "./checkbox-field"
import { DatetimeField } from "./datetime-field"
import { FieldsetPageField } from "./fieldset-page-field"
import { FileField } from "./file-field"
import { NumberField } from "./number-field"
import { OptionsField } from "./options-field"
import { PageRefField } from "./page-ref-field"
import { CommentsField, PageTableField, UnknownField } from "./readonly-fields"
import { RepeaterField } from "./repeater-field"
import { RichTextField } from "./richtext-field"
import { TextareaField, TextField } from "./text-field"
import type { FieldProps } from "./types"

/**
 * The component for each JsonApi field kind (site/modules/JsonApi/AGENTS.md → Field values).
 * To support a new kind (a custom fieldtype with its own JsonApi kind), add a component in
 * this folder and register it here.
 */
export const fieldComponents: Record<string, ComponentType<FieldProps>> = {
  text: TextField,
  email: TextField,
  url: TextField,
  selector: TextField,
  module: TextField,
  textarea: TextareaField,
  richtext: RichTextField,
  integer: NumberField,
  float: NumberField,
  decimal: NumberField,
  checkbox: CheckboxField,
  toggle: ToggleField,
  datetime: DatetimeField,
  options: OptionsField,
  page: PageRefField,
  file: FileField,
  image: FileField,
  repeater: RepeaterField,
  fieldsetPage: FieldsetPageField,
  pageTable: PageTableField,
  comments: CommentsField,
}

/** One field, rendered by the component for its kind */
export function FieldControl(props: FieldProps) {
  const Component = fieldComponents[props.field.kind] ?? UnknownField
  return <Component {...props} />
}
