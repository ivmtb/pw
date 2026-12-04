import { useEffect, useRef, useState, type DragEvent } from "react"
import { useMutation } from "@tanstack/react-query"
import { IconFile, IconPhoto, IconTrash, IconUpload } from "@tabler/icons-react"

import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Spinner } from "@/components/ui/spinner"
import { toast } from "@/components/ui/toast"
import { ApiError } from "@/lib/api"
import { fileSchema, pw, type PwFile } from "@/lib/pw"
import { cn } from "@/lib/utils"
import { FieldShell, fieldId } from "./field-shell"
import { MultiLanguage } from "./multi-language"
import type { FieldProps } from "./types"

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
 * File and image fields. Uploads and removals are saved in Core right away (files endpoint,
 * also on repeater items and FieldsetPages); descriptions are saved with the form. Core
 * enforces extensions, size and max files again.
 */
export function FileField({ field, value, onChange, editable, path, ctx }: FieldProps) {
  const inputRef = useRef<HTMLInputElement>(null)
  const [dragging, setDragging] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [preview, setPreview] = useState<string | null>(null)

  const isImage = field.kind === "image"
  const files = toFiles(value)
  const maxFiles = field.maxFiles ?? 0
  const single = maxFiles === 1
  const extensions = (field.extensions ?? []).map((e) => e.toLowerCase())
  const label = field.label || field.name
  const pageId = ctx.pageId

  useEffect(() => () => {
    if (preview) URL.revokeObjectURL(preview)
  }, [preview])

  const upload = useMutation({
    mutationFn: (list: File[]) => pw.uploadFiles(pageId!, field.name, list),
    onSuccess: (result) => {
      onChange(result.value, { committed: true })
      toast.add({ title: `${label} uploaded`, type: "success" })
    },
    onError: (e) => setError(e instanceof ApiError ? Object.values(e.errors)[0] ?? e.message : "Upload failed. Try again."),
    onSettled: () => setPreview(null),
  })

  const remove = useMutation({
    mutationFn: (basename: string) => pw.deleteFile(pageId!, field.name, basename),
    onSuccess: (_, basename) => {
      const rest = files.filter((f) => f.basename !== basename)
      onChange(single || (!field.multiple && !Array.isArray(value)) ? (rest[0] ?? null) : rest, { committed: true })
      toast.add({ title: `${label} removed` })
    },
    onError: () => toast.add({ title: "Couldn't remove the file", description: "Try again.", type: "error" }),
  })

  function setDescription(basename: string, description: unknown) {
    const next = files.map((f) => (f.basename === basename ? { ...f, description } : f))
    onChange(Array.isArray(value) ? next : (next[0] ?? null))
  }

  function check(list: File[]): string | null {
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
    if (!selected.length) return
    const problem = check(selected)
    setError(problem)
    if (problem) return
    if (isImage && single) setPreview(URL.createObjectURL(selected[0]))
    upload.mutate(selected)
  }

  function onDrop(event: DragEvent) {
    event.preventDefault()
    setDragging(false)
    if (editable && pageId !== null && !upload.isPending) start(Array.from(event.dataTransfer.files))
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
  const id = fieldId(path)

  return (
    <FieldShell field={field} path={path} error={error ?? ctx.errors[path]} editable={editable}>
      <div className="flex flex-col gap-3">
        {(shown.length > 0 || preview) && (
          <ul className="grid gap-3 sm:grid-cols-[repeat(auto-fill,minmax(12rem,1fr))]">
            {preview && (
              <li className="relative flex aspect-4/3 items-center justify-center overflow-hidden rounded-lg border bg-muted">
                <img src={preview} alt="" className="max-h-full max-w-full object-contain opacity-60" />
                <Spinner className="absolute" />
              </li>
            )}
            {shown.map((file) => (
              <li key={file.basename} className="flex flex-col gap-2 rounded-lg border p-2">
                {isImage ? (
                  <a
                    href={file.url}
                    target="_blank"
                    rel="noopener"
                    className="flex aspect-4/3 items-center justify-center overflow-hidden rounded-md bg-muted"
                  >
                    <img
                      src={file.url}
                      alt={typeof file.description === "string" ? file.description : file.basename}
                      loading="lazy"
                      className="max-h-full max-w-full object-contain"
                    />
                  </a>
                ) : (
                  <a href={file.url} target="_blank" rel="noopener" className="flex items-center gap-2 text-sm break-all underline-offset-4 hover:underline">
                    <IconFile className="size-4 shrink-0 text-muted-foreground" />
                    {file.basename}
                  </a>
                )}
                <div className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                  <span className="truncate tabular-nums">
                    {file.width && file.height ? `${file.width}×${file.height}, ` : ""}
                    {formatSize(file.filesize)}
                  </span>
                  {editable && pageId !== null && (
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
                <MultiLanguage
                  value={file.description ?? ""}
                  onChange={(d) => setDescription(file.basename, d)}
                  languages={typeof file.description === "object" && file.description ? ctx.languages : []}
                  id={`${id}-${file.basename}-description`}
                  render={(text, set, inputId) => (
                    <Input
                      id={inputId}
                      value={text}
                      onChange={(event) => set(event.target.value)}
                      disabled={!editable}
                      placeholder={isImage ? "Alternative text" : "Description"}
                      aria-label={`${isImage ? "Alternative text" : "Description"} for ${file.basename}`}
                      className="h-8 text-xs"
                    />
                  )}
                />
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
            <p className="text-sm text-muted-foreground">Drop {single ? "a file" : "files"} here or</p>
            <Button type="button" variant="outline" size="sm" disabled={upload.isPending} onClick={() => inputRef.current?.click()}>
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
              accept={extensions.map((e) => `.${e}`).join(",") || undefined}
              multiple={!single}
              onChange={(event) => {
                start(Array.from(event.target.files ?? []))
                event.target.value = ""
              }}
            />
          </div>
        )}
        {pageId === null && editable && <p className="text-sm text-muted-foreground">You can add files after saving.</p>}
        {!canAdd && !files.length && pageId !== null && <p className="text-sm text-muted-foreground">No files</p>}
      </div>
    </FieldShell>
  )
}
