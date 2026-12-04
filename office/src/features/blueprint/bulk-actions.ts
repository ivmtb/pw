import { IconTrash, IconWorldDownload, IconWorldUpload } from "@tabler/icons-react"

import { runEach, type BulkAction } from "@/components/bulk-actions"
import { setItemPublished, trashItem, type Item } from "./api"

const items = (count: number) => (count === 1 ? "1 item" : `${count} items`)

/**
 * Actions for selected rows of the items list (<BulkActionBar> in routes/_app/items/index.tsx).
 * Each one applies only to the rows the user may change, as `page.access` from Core says.
 */
export const itemBulkActions: BulkAction<Item>[] = [
  {
    label: "Publish",
    icon: IconWorldUpload,
    appliesTo: (item) => !item.published && item.access.publish,
    run: (rows) => runEach(rows, (item) => setItemPublished(item.id, true)),
    success: (count) => `${items(count)} published`,
    failure: (count) => `Couldn't publish ${items(count)}`,
  },
  {
    label: "Unpublish",
    icon: IconWorldDownload,
    appliesTo: (item) => item.published && item.access.publish,
    run: (rows) => runEach(rows, (item) => setItemPublished(item.id, false)),
    success: (count) => `${items(count)} unpublished`,
    failure: (count) => `Couldn't unpublish ${items(count)}`,
  },
  {
    label: "Delete",
    icon: IconTrash,
    variant: "destructive",
    appliesTo: (item) => item.access.delete,
    confirm: (count) => ({
      title: `Delete ${items(count)}?`,
      description: "They move to the trash in the System panel, where an administrator can restore them.",
      action: `Delete ${items(count)}`,
    }),
    run: (rows) => runEach(rows, (item) => trashItem(item.id)),
    success: (count) => `${items(count)} deleted`,
    failure: (count) => `Couldn't delete ${items(count)}`,
  },
]
