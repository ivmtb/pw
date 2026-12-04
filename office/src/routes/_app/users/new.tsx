import { createFileRoute, useNavigate } from "@tanstack/react-router"

import { PageHeader } from "@/components/page-header"
import { UserForm } from "@/features/users/user-form"

/** Add a user (details only), then their screen opens on the Roles tab. */
export const Route = createFileRoute("/_app/users/new")({
  staticData: { title: "Add user" },
  component: NewUserPage,
})

function NewUserPage() {
  const navigate = useNavigate()

  return (
    <>
      <PageHeader title="Add user" description="Fill in their details. You give them roles next." />
      <div className="max-w-3xl">
        <UserForm
          onCancel={() => navigate({ to: "/users" })}
          onSaved={(user) => navigate({ to: "/users/$id", params: { id: user.id }, search: { tab: "roles" } })}
        />
      </div>
    </>
  )
}
