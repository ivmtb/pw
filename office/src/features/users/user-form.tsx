import { useEffect } from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useForm } from "react-hook-form"

import { FormInput, useFormMutation } from "@/components/custom-form"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from "@/components/ui/card"
import { FieldGroup } from "@/components/ui/field"
import { Spinner } from "@/components/ui/spinner"
import {
  createUser,
  createUserFormSchema,
  editUserFormSchema,
  updateUser,
  userKeys,
  type UserDetail,
  type UserFormValues,
} from "./api"

const emptyValues: UserFormValues = { first_name: "", last_name: "", email: "", name: "", phone: "", password: "" }

const toFormValues = (user: UserDetail): UserFormValues => ({
  first_name: user.fields.first_name ?? "",
  last_name: user.fields.last_name ?? "",
  email: user.email,
  name: user.name,
  phone: user.fields.phone ?? "",
  password: "",
})

/**
 * A user's details on a page (custom form in a Card): name, contact, user name, password.
 * Without `user` it adds a user. Roles have their own tab (user-roles-form.tsx), status
 * the Deactivate action (user-status-dialogs.tsx).
 */
export function UserForm({
  user,
  onCancel,
  onSaved,
}: {
  user?: UserDetail
  onCancel?: () => void
  onSaved?: (user: UserDetail) => void
}) {
  const isNew = !user
  const canSetPassword = isNew || user.access.roles

  const form = useForm<UserFormValues>({
    resolver: zodResolver(isNew ? createUserFormSchema : editUserFormSchema),
    defaultValues: user ? toFormValues(user) : emptyValues,
  })

  // After a save (or a refetch) show Core's values; the password field empties again
  useEffect(() => {
    if (user) form.reset(toFormValues(user))
  }, [user, form])

  const save = useFormMutation({
    form,
    mutationFn: (values: UserFormValues) => (user ? updateUser(user.id, values) : createUser(values)),
    invalidates: [userKeys.all],
    successMessage: isNew ? "User added" : "User saved",
    errorMessage: isNew ? "Couldn't add the user" : "Couldn't save the user",
    onSuccess: onSaved,
  })

  return (
    <form noValidate onSubmit={form.handleSubmit((values) => save.mutate(values))}>
      <Card>
        <CardHeader>
          <CardTitle>Details</CardTitle>
          <CardDescription>
            {isNew
              ? "They log in with their email or user name and the password you set."
              : user.isSelf
                ? "This is your account. Another administrator changes its password."
                : "Changes apply the next time they load a page."}
          </CardDescription>
        </CardHeader>
        <CardContent>
          <FieldGroup>
            <div className="grid gap-4 sm:grid-cols-2">
              <FormInput control={form.control} name="first_name" label="First name" autoComplete="off" autoFocus={isNew} />
              <FormInput control={form.control} name="last_name" label="Last name" autoComplete="off" />
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
              <FormInput control={form.control} name="email" label="Email" type="email" required autoComplete="off" />
              <FormInput control={form.control} name="phone" label="Phone" type="tel" autoComplete="off" />
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
              <FormInput
                control={form.control}
                name="name"
                label="User name"
                autoComplete="off"
                description={isNew ? "Leave empty to make one from the email." : "They can log in with it instead of the email."}
              />
              <FormInput
                control={form.control}
                name="password"
                label={isNew ? "Password" : "New password"}
                type="password"
                autoComplete="new-password"
                required={isNew}
                disabled={!canSetPassword}
                description={
                  !canSetPassword
                    ? "You can't change your own password here."
                    : isNew
                      ? "At least 8 characters, with a letter and a digit."
                      : "Leave empty to keep the current password."
                }
              />
            </div>
          </FieldGroup>
        </CardContent>
        <CardFooter className="justify-end gap-2 border-t">
          {onCancel && (
            <Button type="button" variant="outline" onClick={onCancel}>
              Cancel
            </Button>
          )}
          <Button type="submit" disabled={save.isPending}>
            {save.isPending && <Spinner data-icon="inline-start" />}
            {isNew ? "Add user" : "Save user"}
          </Button>
        </CardFooter>
      </Card>
    </form>
  )
}
