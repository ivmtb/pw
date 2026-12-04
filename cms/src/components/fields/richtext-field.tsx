import { useCallback, useEffect, useRef, useState, type KeyboardEvent } from "react"
import {
  IconBold,
  IconCode,
  IconClearFormatting,
  IconH2,
  IconH3,
  IconItalic,
  IconLink,
  IconLinkOff,
  IconList,
  IconListNumbers,
  IconPilcrow,
  type Icon,
} from "@tabler/icons-react"

import { Button } from "@/components/ui/button"
import { Textarea } from "@/components/ui/textarea"
import { cn } from "@/lib/utils"
import { FieldShell, fieldId } from "./field-shell"
import { MultiLanguage } from "./multi-language"
import type { FieldProps } from "./types"

/** Elements and attributes the editor keeps when loading HTML (Sanitizer API, where supported) */
const ALLOWED = {
  elements: ["p", "br", "strong", "b", "em", "i", "u", "s", "a", "h2", "h3", "h4", "ul", "ol", "li", "blockquote", "code", "pre", "hr", "img", "figure", "figcaption", "table", "thead", "tbody", "tr", "th", "td"],
  attributes: ["href", "target", "rel", "src", "alt", "width", "height", "title"],
}

/** Put Core's HTML into the editor, sanitized with the native Sanitizer API when available */
function setEditorHtml(el: HTMLElement, html: string) {
  const native = el as HTMLElement & { setHTML?: (html: string, options: object) => void }
  if (typeof native.setHTML === "function") native.setHTML(html, { sanitizer: ALLOWED })
  else el.innerHTML = html // stored by editors through Core; pastes are plain text only
}

type Command = { label: string; icon: Icon; command: string; arg?: string; state?: string }

/** Toolbar commands (document.execCommand names), in groups */
const COMMANDS: Command[][] = [
  [
    { label: "Bold", icon: IconBold, command: "bold", state: "bold" },
    { label: "Italic", icon: IconItalic, command: "italic", state: "italic" },
  ],
  [
    { label: "Paragraph", icon: IconPilcrow, command: "formatBlock", arg: "<p>" },
    { label: "Heading 2", icon: IconH2, command: "formatBlock", arg: "<h2>" },
    { label: "Heading 3", icon: IconH3, command: "formatBlock", arg: "<h3>" },
  ],
  [
    { label: "Bulleted list", icon: IconList, command: "insertUnorderedList", state: "insertUnorderedList" },
    { label: "Numbered list", icon: IconListNumbers, command: "insertOrderedList", state: "insertOrderedList" },
  ],
  [
    { label: "Add link", icon: IconLink, command: "createLink" },
    { label: "Remove link", icon: IconLinkOff, command: "unlink" },
    { label: "Clear formatting", icon: IconClearFormatting, command: "removeFormat" },
  ],
]

/**
 * Rich text (a textarea field with HTML content type): a contentEditable editor with a
 * formatting toolbar (bold, italic, headings, lists, links) and an HTML source view. Pasting
 * inserts plain text, so foreign markup and scripts never enter the content.
 */
function RichTextEditor({
  value,
  onChange,
  id,
  disabled,
  invalid,
  label,
}: {
  value: string
  onChange: (html: string) => void
  id: string
  disabled: boolean
  invalid: boolean
  label: string
}) {
  const editorRef = useRef<HTMLDivElement>(null)
  const toolbarRef = useRef<HTMLDivElement>(null)
  const lastHtml = useRef<string | null>(null)
  const [source, setSource] = useState(false)
  const [active, setActive] = useState<Record<string, boolean>>({})

  // Load new values from outside (initial load, discard, save), not our own edits
  useEffect(() => {
    const el = editorRef.current
    if (!el || source || value === lastHtml.current) return
    setEditorHtml(el, value)
    lastHtml.current = value
  }, [value, source])

  const emit = useCallback(() => {
    const el = editorRef.current
    if (!el) return
    const html = el.innerHTML === "<br>" ? "" : el.innerHTML
    lastHtml.current = html
    onChange(html)
  }, [onChange])

  const refreshState = useCallback(() => {
    setActive({
      bold: document.queryCommandState("bold"),
      italic: document.queryCommandState("italic"),
      insertUnorderedList: document.queryCommandState("insertUnorderedList"),
      insertOrderedList: document.queryCommandState("insertOrderedList"),
    })
  }, [])

  function exec(command: string, arg?: string) {
    editorRef.current?.focus()
    document.execCommand(command, false, arg)
    emit()
    refreshState()
  }

  function run(command: Command) {
    if (command.command === "createLink") {
      const url = window.prompt("Link address (https://… or /page/)")
      if (url) exec("createLink", url)
      return
    }
    exec(command.command, command.arg)
  }

  // Roving tab stop where `focusgroup` isn't supported: one Tab stop, arrows move inside
  const hasFocusgroup = "focusGroup" in HTMLElement.prototype
  function onToolbarKeyDown(event: KeyboardEvent<HTMLDivElement>) {
    if (hasFocusgroup) return
    const items = Array.from(toolbarRef.current?.querySelectorAll<HTMLButtonElement>("button") ?? [])
    const index = items.indexOf(document.activeElement as HTMLButtonElement)
    const rtl = getComputedStyle(event.currentTarget).direction === "rtl"
    const steps: Record<string, number> = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1 }
    let next = -1
    if (event.key in steps) next = (index + steps[event.key] + items.length) % items.length
    else if (event.key === "Home") next = 0
    else if (event.key === "End") next = items.length - 1
    if (next < 0) return
    event.preventDefault()
    items[next].focus()
  }
  useEffect(() => {
    if (hasFocusgroup) return
    const items = Array.from(toolbarRef.current?.querySelectorAll<HTMLButtonElement>("button") ?? [])
    items.forEach((b, i) => (b.tabIndex = i ? -1 : 0))
    const bar = toolbarRef.current
    const onFocusIn = (event: FocusEvent) => {
      if (items.includes(event.target as HTMLButtonElement)) items.forEach((b) => (b.tabIndex = b === event.target ? 0 : -1))
    }
    bar?.addEventListener("focusin", onFocusIn)
    return () => bar?.removeEventListener("focusin", onFocusIn)
  }, [hasFocusgroup, source])

  return (
    <div
      className={cn(
        "overflow-hidden rounded-md border border-input bg-transparent shadow-xs focus-within:border-ring focus-within:ring-3 focus-within:ring-ring/50 dark:bg-input/30",
        invalid && "border-destructive ring-destructive/20",
        disabled && "opacity-50"
      )}
    >
      {!disabled && (
        <div
          ref={toolbarRef}
          role="toolbar"
          aria-label={`${label} formatting`}
          aria-controls={id}
          {...({ focusgroup: "toolbar wrap" } as object)}
          onKeyDown={onToolbarKeyDown}
          className="flex flex-wrap items-center gap-1 border-b bg-muted/40 p-1"
        >
          {!source &&
            COMMANDS.map((group, gi) => (
              <div key={gi} role="group" className="flex items-center gap-0.5 border-r pr-1 last:border-r-0">
                {group.map((command) => (
                  <Button
                    key={command.label}
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    aria-label={command.label}
                    title={command.label}
                    aria-pressed={command.state ? !!active[command.state] : undefined}
                    className="aria-pressed:bg-accent aria-pressed:text-accent-foreground"
                    onMouseDown={(event) => event.preventDefault()}
                    onClick={() => run(command)}
                  >
                    <command.icon aria-hidden="true" />
                  </Button>
                ))}
              </div>
            ))}
          <Button
            type="button"
            variant="ghost"
            size="sm"
            className="ml-auto aria-pressed:bg-accent"
            aria-pressed={source}
            onClick={() => setSource(!source)}
          >
            <IconCode data-icon="inline-start" aria-hidden="true" />
            HTML
          </Button>
        </div>
      )}
      {source ? (
        <Textarea
          id={id}
          value={value}
          onChange={(event) => {
            lastHtml.current = null
            onChange(event.target.value)
          }}
          rows={10}
          className="rounded-none border-0 font-mono text-xs shadow-none focus-visible:ring-0"
          spellCheck={false}
        />
      ) : (
        <div
          ref={editorRef}
          id={id}
          role="textbox"
          aria-multiline="true"
          aria-label={label}
          aria-invalid={invalid || undefined}
          contentEditable={!disabled}
          suppressContentEditableWarning
          onInput={emit}
          onKeyUp={refreshState}
          onMouseUp={refreshState}
          onPaste={(event) => {
            event.preventDefault()
            document.execCommand("insertText", false, event.clipboardData.getData("text/plain"))
          }}
          className="prose-cms min-h-40 px-3 py-2 text-sm outline-none [&_a]:underline [&_h2]:text-lg [&_h2]:font-semibold [&_h3]:font-semibold [&_li]:ml-5 [&_ol]:list-decimal [&_p]:my-2 [&_ul]:list-disc"
        />
      )}
    </div>
  )
}

/** Rich text (HTML) fields; multi-language with tabs. */
export function RichTextField({ field, value, onChange, editable, path, ctx }: FieldProps) {
  return (
    <FieldShell field={field} path={path} error={ctx.errors[path]} editable={editable}>
      <MultiLanguage
        value={value}
        onChange={onChange}
        languages={field.multilanguage ? ctx.languages : []}
        id={fieldId(path)}
        render={(html, set, id, lang) => (
          <RichTextEditor
            key={lang?.name ?? "single"}
            value={html}
            onChange={set}
            id={id}
            disabled={!editable}
            invalid={!!ctx.errors[path]}
            label={field.label || field.name}
          />
        )}
      />
    </FieldShell>
  )
}
