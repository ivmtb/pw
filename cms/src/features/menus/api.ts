/** Fields shown in the menu tree (Cms module's website_menu_item) */
export const MENU_ITEM_FIELDS = "link_type,link_page,link_url,new_tab"

type Obj = Record<string, unknown>

/** Whether the item links to another address (link_type "url") or a page */
export function linkType(fields: Obj | undefined): "page" | "url" | null {
  const type = (fields?.link_type as Obj | null | undefined)?.value
  return type === "page" || type === "url" ? type : null
}

/** Where a menu item links: the page's title, the URL, or "" */
export function linkLabel(fields: Obj | undefined): string {
  const type = linkType(fields)
  const page = fields?.link_page as Obj | null | undefined
  const url = typeof fields?.link_url === "string" ? fields.link_url : ""
  if (type === "url") return url
  if (page && typeof page.title === "string") return page.title
  return type === "page" ? "" : url
}
