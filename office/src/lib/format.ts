const dateTime = new Intl.DateTimeFormat(undefined, { dateStyle: "medium", timeStyle: "short" })
const date = new Intl.DateTimeFormat(undefined, { dateStyle: "medium" })

/** ISO 8601 string from Core → local date and time, e.g. "2 Dec 2026, 10:43" */
export const formatDateTime = (iso: string) => dateTime.format(new Date(iso))

/** ISO 8601 string from Core → local date, e.g. "2 Dec 2026" */
export const formatDate = (iso: string) => date.format(new Date(iso))
