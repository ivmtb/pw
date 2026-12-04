import { useEffect } from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { Controller, useForm } from "react-hook-form"

import { useFormMutation } from "@/components/custom-form"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from "@/components/ui/card"
import { Checkbox } from "@/components/ui/checkbox"
import {
  Field,
  FieldContent,
  FieldDescription,
  FieldError,
  FieldGroup,
  FieldLabel,
  FieldLegend,
  FieldSet,
} from "@/components/ui/field"
import { Spinner } from "@/components/ui/spinner"
import {
  roleDescription,
  roleLabel,
  rolesFormSchema,
  updateUserRoles,
  userKeys,
  type RolesFormValues,
  type UserDetail,
} from "./api"

/** Only roles Core lets the current user give: the others aren't sent (Core keeps them) */
const toFormValues = (user: UserDetail): RolesFormValues => ({
  roles: user.roles.filter((role) => user.assignableRoles.includes(role)),
})

/**
 * A user's roles (custom form in a Card, Roles tab of the user's screen): one checkbox per
 * role the current user may give (`assignableRoles` from Core), with labels and hints from
 * roles.json. Roles the user has that the current user can't give are shown as fixed.
 */
export function UserRolesForm({ user }: { user: UserDetail }) {
  const canChange = user.access.roles
  const fixedRoles = user.roles.filter((role) => !user.assignableRoles.includes(role))

  const form = useForm<RolesFormValues>({ resolver: zodResolver(rolesFormSchema), defaultValues: toFormValues(user) })

  useEffect(() => {
    form.reset(toFormValues(user))
  }, [user, form])

  const save = useFormMutation({
    form,
    mutationFn: (values: RolesFormValues) => updateUserRoles(user.id, values),
    invalidates: [userKeys.all],
    successMessage: "Roles saved",
    errorMessage: "Couldn't save the roles",
  })

  return (
    <form noValidate onSubmit={form.handleSubmit((values) => save.mutate(values))}>
      <Card>
        <CardHeader>
          <CardTitle>Roles</CardTitle>
          <CardDescription>
            {canChange
              ? "What they can open and do. Office user lets them open Office."
              : "You can't change your own roles. Another administrator can."}
          </CardDescription>
        </CardHeader>
        <CardContent>
          <Controller
            control={form.control}
            name="roles"
            render={({ field, fieldState }) => (
              <FieldSet data-invalid={fieldState.invalid} data-disabled={!canChange || undefined}>
                <FieldLegend className="sr-only">Roles</FieldLegend>
                <FieldGroup data-slot="checkbox-group" className="gap-4">
                  {user.assignableRoles.map((role) => {
                    const id = `role-${role}`
                    return (
                      <Field key={role} orientation="horizontal" data-disabled={!canChange || undefined}>
                        <Checkbox
                          id={id}
                          checked={field.value.includes(role)}
                          disabled={!canChange}
                          aria-invalid={fieldState.invalid}
                          onCheckedChange={(next) =>
                            field.onChange(next === true ? [...field.value, role] : field.value.filter((r) => r !== role))
                          }
                        />
                        <FieldContent>
                          <FieldLabel htmlFor={id}>{roleLabel(role)}</FieldLabel>
                          {roleDescription(role) && <FieldDescription>{roleDescription(role)}</FieldDescription>}
                        </FieldContent>
                      </Field>
                    )
                  })}
                  {fixedRoles.map((role) => (
                    <Field key={role} orientation="horizontal" data-disabled>
                      <Checkbox id={`role-${role}`} checked disabled />
                      <FieldContent>
                        <FieldLabel htmlFor={`role-${role}`}>{roleLabel(role)}</FieldLabel>
                        <FieldDescription>You can't give or take this role.</FieldDescription>
                      </FieldContent>
                    </Field>
                  ))}
                </FieldGroup>
                <FieldError errors={[fieldState.error]} />
              </FieldSet>
            )}
          />
        </CardContent>
        {canChange && (
          <CardFooter className="justify-end border-t">
            <Button type="submit" disabled={save.isPending}>
              {save.isPending && <Spinner data-icon="inline-start" />}
              Save roles
            </Button>
          </CardFooter>
        )}
      </Card>
    </form>
  )
}
