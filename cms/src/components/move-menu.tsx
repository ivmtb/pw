import { IconArrowBarLeft, IconArrowBarRight, IconArrowDown, IconArrowUp, IconArrowsMove } from "@tabler/icons-react"

import { DropdownMenuItem, DropdownMenuSub, DropdownMenuSubContent, DropdownMenuSubTrigger } from "@/components/ui/dropdown-menu"
import type { MoveActions } from "@/components/sortable-tree"

/**
 * "Move" submenu for a sortable-tree row: the keyboard and screen reader way to do what drag
 * and drop does. Renders nothing when no move is possible.
 */
export function MoveMenu({ move, intoLabel = "Into the item above", outLabel = "Out of its parent" }: { move: MoveActions; intoLabel?: string; outLabel?: string }) {
  if (!move.up && !move.down && !move.indent && !move.outdent) return null
  return (
    <DropdownMenuSub>
      <DropdownMenuSubTrigger>
        <IconArrowsMove />
        Move
      </DropdownMenuSubTrigger>
      <DropdownMenuSubContent className="min-w-52">
        <DropdownMenuItem disabled={!move.up} onClick={move.up}>
          <IconArrowUp />
          Up
        </DropdownMenuItem>
        <DropdownMenuItem disabled={!move.down} onClick={move.down}>
          <IconArrowDown />
          Down
        </DropdownMenuItem>
        <DropdownMenuItem disabled={!move.indent} onClick={move.indent}>
          <IconArrowBarRight />
          {intoLabel}
        </DropdownMenuItem>
        <DropdownMenuItem disabled={!move.outdent} onClick={move.outdent}>
          <IconArrowBarLeft />
          {outLabel}
        </DropdownMenuItem>
      </DropdownMenuSubContent>
    </DropdownMenuSub>
  )
}
