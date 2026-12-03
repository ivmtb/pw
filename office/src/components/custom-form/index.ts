/**
 * Building blocks for hand-built forms (React Hook Form + zod + shadcn Field).
 * The form itself lives in its feature folder (features/{name}/…-dialog.tsx or …-form.tsx).
 * For a form that should match the ProcessWire admin's form for a template, use page-form.
 * See office/AGENTS.md → "Forms".
 */
export { FormCheckbox, FormInput, FormSelect, FormSwitch, FormTextarea } from "./fields"
export { FormDialog } from "./form-dialog"
export { useFormMutation } from "./use-form-mutation"
