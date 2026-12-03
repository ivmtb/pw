import { useEffect, useId, useRef, useState, type DragEvent } from "react"
import { useMutation } from "@tanstack/react-query"
import { IconFile, IconPhoto, IconTrash, IconUpload } from "@tabler/icons-react"

import { Button } from "@/components/ui/button"
import { Field, FieldDescription, FieldError, FieldLabel } from "@/components/ui/field"
import { Spinner } from "@/components/ui/spinner"
import { toast } from "@/components/ui/toast"
import { ApiError } from "@/lib/api"
import { cn } from "@/lib/utils"
import { fileSchema, pw, type FieldDescriptor, type PwFile } from "@/lib/pw"

const formatSize = (bytes: number) =>
  bytes < 1024 ? `${bytes} B` : bytes < 1024 * 1024 ? `${(bytes / 1024).toFixed(0)} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`

/** JsonApi file/image value (one object, a list, or null) → list */
function toFiles(value: unknown): PwFile[] {
  const list = Array.isArray(value) ? value : value ? [value] : []
  return list.flatMap((item) => {
    const parsed = fileSchema.safeParse(item)
    return parsed.success ? [parsed.data] : []
  })
}

/**
 * Upload control for a ProcessWire file or image field. Files are saved right away
 * (JsonApi upload endpoint), not with the form's Save button. Core enforces extensions,
 * size and max files again.
 */
export function FileField({
  field,
  pageId,
  value,
  editable,
  onChanged,
}: {
  field: FieldDescriptor
  /** null on a create form: files can be added once the page is saved */
  pageId: number | null
  value: unknown
  editable: boolean
  /** Called after an upload or removal, to refetch the page */
  onChanged: () => void | Promise<void>
}) {
  const id = useId()
  const inputRef = useRef<HTMLInputElement>(null)
  const [dragging, setDragging] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [preview, setPreview] = useState<string | null>(null)

  const isImage = field.kind === "image"
  const files = toFiles(value)
  const maxFiles = field.maxFiles ?? 0
  const single = maxFiles === 1
  const extensions = (field.extensions ?? []).map((e) => e.toLowerCase())
  const accept = extensions.map((e) => `.${e}`).join(",") || undefined
  const label = field.label || field.name

  useEffect(() => () => {
    if (preview) URL.revokeObjectURL(preview)
  }, [preview])

  const upload = useMutation({
    mutationFn: (list: File[]) => pw.uploadFiles(pageId!, field.name, list),
    onSuccess: async () => {
      await onChanged()
      toast.add({ title: `${label} uploaded`, type: "success" })
    },
    onError: (e) => setError(e instanceof ApiError ? Object.values(e.errors)[0] ?? e.message : "Upload failed. Try again."),
    onSettled: () => setPreview(null),
  })

  const remove = useMutation({
    mutationFn: (basename: string) => pw.deleteFile(pageId!, field.name, basename),
    onSuccess: async () => {
      await onChanged()
      toast.add({ title: `${label} removed` })
    },
    onError: () => toast.add({ title: `Couldn't remove the file`, description: "Try again.", type: "error" }),
  })

  function check(list: File[]): string | null {
    if (!list.length) return null
    if (!single && maxFiles && files.length + list.length > maxFiles) return `You can add ${maxFiles - files.length} more file(s).`
    for (const file of list) {
      const ext = file.name.split(".").pop()?.toLowerCase() ?? ""
      if (extensions.length && !extensions.includes(ext)) return `${file.name}: use ${extensions.join(", ")}.`
      if (field.maxFilesize && file.size > field.maxFilesize) return `${file.name} is larger than ${formatSize(field.maxFilesize)}.`
    }
    return null
  }

  function start(list: File[]) {
    const selected = single ? list.slice(0, 1) : list
    const problem = check(selected)
    setError(problem)
    if (problem || !selected.length) return
    if (isImage && single) setPreview(URL.createObjectURL(selected[0]))
    upload.mutate(selected)
  }

  function onDrop(event: DragEvent) {
    event.preventDefault()
    setDragging(false)
    if (editable && !upload.isPending) start(Array.from(event.dataTransfer.files))
  }

  const hint = [
    extensions.length ? extensions.join(", ").toUpperCase() : null,
    field.maxFilesize ? `up to ${formatSize(field.maxFilesize)}` : null,
    !single && maxFiles ? `max ${maxFiles} files` : null,
  ]
    .filter(Boolean)
    .join(", ")

  const shown = preview && single ? [] : files
  const canAdd = editable && pageId !== null && (single || !maxFiles || files.length < maxFiles)

  return (
    <Field data-invalid={!!error || undefined} data-disabled={!editable || undefined}>
      <FieldLabel htmlFor={id}>
        {label}
        {field.required && <span aria-hidden="true" className="text-destructive">*</span>}
      </FieldLabel>
      {field.description && <FieldDescription>{field.description}</FieldDescription>}

      <div className="flex flex-col gap-3">
        {(shown.length > 0 || preview) && (
          <ul className="flex flex-wrap gap-3">
            {preview && (
              <li className="relative flex size-32 items-center justify-center overflow-hidden rounded-lg border bg-muted">
                <img src={preview} alt="" className="max-h-full max-w-full object-contain opacity-60" />
                <Spinner className="absolute" />
              </li>
            )}
            {shown.map((file) => (
              <li key={file.basename} className="flex flex-col gap-2">
                {isImage ? (
                  <a
                    href={file.url}
                    target="_blank"
                    rel="noopener"
                    className="flex size-32 items-center justify-center overflow-hidden rounded-lg border bg-muted p-2"
                  >
                    <img src={file.url} alt={file.description || file.basename} className="max-h-full max-w-full object-contain" />
                  </a>
                ) : (
                  <a href={file.url} target="_blank" rel="noopener" className="flex items-center gap-2 text-sm underline-offset-4 hover:underline">
                    <IconFile className="size-4 text-muted-foreground" />
                    {file.basename}
                  </a>
                )}
                <div className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                  <span className="truncate tabular-nums">
                    {file.width && file.height ? `${file.width}×${file.height}, ` : ""}
                    {formatSize(file.filesize)}
                  </span>
                  {editable && (
                    <Button
                      type="button"
                      variant="ghost"
                      size="icon-sm"
                      aria-label={`Remove ${file.basename}`}
                      disabled={remove.isPending}
                      onClick={() => remove.mutate(file.basename)}
                    >
                      <IconTrash />
                    </Button>
                  )}
                </div>
              </li>
            ))}
          </ul>
        )}

        {canAdd && (
          <div
            onDragOver={(event) => {
              event.preventDefault()
              setDragging(true)
            }}
            onDragLeave={() => setDragging(false)}
            onDrop={onDrop}
            className={cn(
              "flex flex-col items-center justify-center gap-2 rounded-lg border border-dashed px-4 py-6 text-center transition-colors",
              dragging ? "border-primary bg-accent" : "bg-muted/40"
            )}
          >
            {isImage ? <IconPhoto className="size-6 text-muted-foreground" /> : <IconUpload className="size-6 text-muted-foreground" />}
            <p className="text-sm text-muted-foreground">
              Drop {single ? "a file" : "files"} here or
            </p>
            <Button
              type="button"
              variant="outline"
              size="sm"
              disabled={upload.isPending}
              onClick={() => inputRef.current?.click()}
            >
              {upload.isPending ? <Spinner data-icon="inline-start" /> : <IconUpload data-icon="inline-start" />}
              {files.length && single ? "Replace file" : "Choose file"}
            </Button>
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <input
              ref={inputRef}
              id={id}
              type="file"
              className="sr-only"
              tabIndex={-1}
              accept={accept}
              multiple={!single}
              aria-invalid={!!error || undefined}
              onChange={(event) => {
                start(Array.from(event.target.files ?? []))
                event.target.value = ""
              }}
            />
          </div>
        )}
        {pageId === null && editable && <p className="text-sm text-muted-foreground">You can add files after saving.</p>}
        {!editable && !files.length && <p className="text-sm text-muted-foreground">No file</p>}
      </div>

      {field.notes && <FieldDescription>{field.notes}</FieldDescription>}
      <FieldError aria-live="polite">{error}</FieldError>
    </Field>
  )
}
