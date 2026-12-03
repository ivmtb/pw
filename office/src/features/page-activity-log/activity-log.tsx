import { useInfiniteQuery, useSuspenseQuery } from "@tanstack/react-query"
import { zodResolver } from "@hookform/resolvers/zod"
import { IconHistory, IconMessagePlus, IconTrash } from "@tabler/icons-react"
import { useState, type KeyboardEvent } from "react"
import { useForm } from "react-hook-form"

import { FormTextarea, useFormMutation } from "@/components/custom-form"
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert"
import { Avatar, AvatarFallback } from "@/components/ui/avatar"
import { Button } from "@/components/ui/button"
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@/components/ui/empty"
import { FieldGroup } from "@/components/ui/field"
import { Separator } from "@/components/ui/separator"
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetTrigger } from "@/components/ui/sheet"
import { Skeleton } from "@/components/ui/skeleton"
import { Spinner } from "@/components/ui/spinner"
import { hasPermission, initials, meQueryOptions } from "@/lib/auth"
import { formatDateTime } from "@/lib/format"
import {
  ADD_PERMISSION,
  MESSAGE_MAX,
  VIEW_PERMISSION,
  activityKeys,
  activityQueryOptions,
  addNote,
  noteFormSchema,
  type ActivityEntry,
  type NoteFormValues,
} from "./api"
import { DeleteEntryDialog } from "./delete-entry-dialog"

/**
 * "Activity" button that opens the page's activity log in a floating drawer: a note box
 * (with `pageactivitylog_add`), then the entries, newest first, with a delete action for
 * superusers. Renders nothing without `pageactivitylog_view`. Entries load when the drawer
 * opens. Put it in the top bar from the record's route:
 *
 *   <HeaderActions><ActivityDrawer pageId={page.id} /></HeaderActions>
 */
export function ActivityDrawer({ pageId }: { pageId: number }) {
  const { data: me } = useSuspenseQuery(meQueryOptions)
  if (!hasPermission(me, VIEW_PERMISSION)) return null

  return (
    <Sheet>
      <SheetTrigger render={<Button variant="ghost" size="sm" aria-label="Activity" />}>
        <IconHistory data-icon="inline-start" />
        <span className="hidden sm:inline">Activity</span>
      </SheetTrigger>
      <SheetContent variant="floating" className="gap-0 sm:max-w-md">
        <SheetHeader>
          <SheetTitle className="flex items-center gap-2">
            <IconHistory aria-hidden="true" className="size-4" />
            Activity
          </SheetTitle>
        </SheetHeader>
        <div className="flex min-h-0 flex-1 flex-col overflow-y-auto">
          {hasPermission(me, ADD_PERMISSION) && (
            <>
              <NoteForm pageId={pageId} />
              <Separator />
            </>
          )}
          <ActivityEntries pageId={pageId} canDelete={!!me.access?.isSuperuser} />
        </div>
      </SheetContent>
    </Sheet>
  )
}

function NoteForm({ pageId }: { pageId: number }) {
  const form = useForm<NoteFormValues>({ resolver: zodResolver(noteFormSchema), defaultValues: { message: "" } })
  const save = useFormMutation({
    form,
    mutationFn: (values: NoteFormValues) => addNote(pageId, values),
    invalidates: [activityKeys.page(pageId)],
    successMessage: "Note added",
    errorMessage: "Couldn't add the note",
    onSuccess: () => form.reset(),
  })
  const submit = form.handleSubmit((values) => save.mutate(values))

  // Ctrl+Enter / Cmd+Enter adds the note, Enter alone is a new line
  const onKeyDown = (event: KeyboardEvent<HTMLTextAreaElement>) => {
    if (event.key === "Enter" && (event.ctrlKey || event.metaKey) && !save.isPending) {
      event.preventDefault()
      void submit()
    }
  }

  return (
    <form noValidate onSubmit={submit} className="p-4 pt-0">
      <FieldGroup className="gap-3">
        <FormTextarea
          control={form.control}
          name="message"
          label="Add a note"
          rows={3}
          maxLength={MESSAGE_MAX}
          onKeyDown={onKeyDown}
          disabled={save.isPending}
        />
        <div className="flex justify-end">
          <Button type="submit" disabled={save.isPending}>
            {save.isPending ? <Spinner data-icon="inline-start" /> : <IconMessagePlus data-icon="inline-start" />}
            Add note
          </Button>
        </div>
      </FieldGroup>
    </form>
  )
}

function ActivityEntries({ pageId, canDelete }: { pageId: number; canDelete: boolean }) {
  const [deleting, setDeleting] = useState<ActivityEntry | null>(null)

  return (
    <>
      <EntryList pageId={pageId} onDelete={canDelete ? setDeleting : undefined} />
      {canDelete && <DeleteEntryDialog pageId={pageId} entry={deleting} onOpenChange={(open) => !open && setDeleting(null)} />}
    </>
  )
}

function EntryList({ pageId, onDelete }: { pageId: number; onDelete?: (entry: ActivityEntry) => void }) {
  const query = useInfiniteQuery(activityQueryOptions(pageId))

  if (query.isPending) {
    return (
      <div className="flex flex-col gap-4 p-4" aria-busy="true">
        {[0, 1, 2].map((i) => (
          <div key={i} className="flex gap-3">
            <Skeleton className="size-8 rounded-full" />
            <div className="flex flex-1 flex-col gap-2">
              <Skeleton className="h-4 w-40" />
              <Skeleton className="h-4 w-full" />
            </div>
          </div>
        ))}
      </div>
    )
  }

  if (query.isError) {
    return (
      <div className="p-4">
        <Alert variant="destructive">
          <AlertTitle>Couldn't load the activity</AlertTitle>
          <AlertDescription>{query.error.message}</AlertDescription>
        </Alert>
      </div>
    )
  }

  const entries = query.data.pages.flatMap((page) => page.items)

  if (entries.length === 0) {
    return (
      <Empty>
        <EmptyHeader>
          <EmptyMedia variant="icon">
            <IconHistory />
          </EmptyMedia>
          <EmptyTitle>No activity yet</EmptyTitle>
          <EmptyDescription>Notes and events for this record will show up here.</EmptyDescription>
        </EmptyHeader>
      </Empty>
    )
  }

  return (
    <div className="flex flex-col gap-4 p-4">
      <ol className="flex flex-col gap-4" aria-label="Activity, newest first">
        {entries.map((entry) => (
          <ActivityItem key={entry.id} entry={entry} onDelete={onDelete && (() => onDelete(entry))} />
        ))}
      </ol>
      {query.hasNextPage && (
        <Button variant="outline" size="sm" className="self-center" onClick={() => query.fetchNextPage()} disabled={query.isFetchingNextPage}>
          {query.isFetchingNextPage && <Spinner data-icon="inline-start" />}
          Show older
        </Button>
      )}
    </div>
  )
}

function ActivityItem({ entry, onDelete }: { entry: ActivityEntry; onDelete?: () => void }) {
  return (
    <li className="flex gap-3">
      <Avatar>
        <AvatarFallback>{initials(entry.createdUser.name)}</AvatarFallback>
      </Avatar>
      <div className="flex min-w-0 flex-1 flex-col gap-1">
        <div className="flex flex-wrap items-baseline gap-x-2">
          <span className="text-sm font-medium">{entry.createdUser.name}</span>
          <time dateTime={entry.created} className="text-xs text-muted-foreground">
            {formatDateTime(entry.created)}
          </time>
        </div>
        <p className="text-sm break-words whitespace-pre-wrap">{entry.message}</p>
      </div>
      {onDelete && (
        <Button variant="ghost" size="icon-sm" onClick={onDelete} aria-label="Delete entry" title="Delete entry">
          <IconTrash />
        </Button>
      )}
    </li>
  )
}
