import { pageWithSchemaQueryOptions } from "@/lib/pw"

/**
 * Site settings: the settings page (the home page, `GET /api/framework/office/` → `settings.pageId`)
 * edited with <PageForm>. Add a field to the home template in a migration and it appears.
 */
export const settingsPageQueryOptions = (pageId: number) => pageWithSchemaQueryOptions(pageId)
