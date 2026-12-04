import { Link } from "@tanstack/react-router"
import { IconChevronDown, IconPlus } from "@tabler/icons-react"

import { Button } from "@/components/ui/button"
import { DropdownMenu, DropdownMenuContent, DropdownMenuGroup, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger } from "@/components/ui/dropdown-menu"

/**
 * "New page": a menu of the website's page templates, each opening the new page form for it.
 */
export function NewPageButton({
  site,
  parent,
  templates,
  labels,
}: {
  site: string
  parent: number
  templates: string[]
  labels: Record<string, string>
}) {
  return (
    <DropdownMenu>
      <DropdownMenuTrigger render={<Button />}>
        <IconPlus data-icon="inline-start" />
        New page
        <IconChevronDown data-icon="inline-end" />
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-auto min-w-52">
        <DropdownMenuGroup>
          <DropdownMenuLabel>Page template</DropdownMenuLabel>
          {templates.map((template) => (
            <DropdownMenuItem key={template} render={<Link to="/$site/pages/new" params={{ site }} search={{ parent, template }} />}>
              {labels[template] ?? template}
            </DropdownMenuItem>
          ))}
        </DropdownMenuGroup>
      </DropdownMenuContent>
    </DropdownMenu>
  )
}
