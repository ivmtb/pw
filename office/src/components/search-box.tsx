import { useEffect, useState } from "react"
import { IconSearch } from "@tabler/icons-react"

import { InputGroup, InputGroupAddon, InputGroupInput } from "@/components/ui/input-group"

/** Search field for lists: updates `onChange` (the URL) 300 ms after typing stops. */
export function SearchBox({
  value,
  onChange,
  placeholder = "Search",
  label = placeholder,
}: {
  value: string
  onChange: (value: string) => void
  placeholder?: string
  /** Accessible name, when the placeholder isn't enough ("Search items") */
  label?: string
}) {
  const [text, setText] = useState(value)
  const [synced, setSynced] = useState(value)

  // The URL changed from elsewhere (back button, "Clear search"): show its value
  if (value !== synced) {
    setSynced(value)
    setText(value)
  }

  useEffect(() => {
    if (text === value) return
    const timer = setTimeout(() => onChange(text), 300)
    return () => clearTimeout(timer)
  }, [text, value, onChange])

  return (
    <InputGroup className="max-w-sm">
      <InputGroupAddon>
        <IconSearch />
      </InputGroupAddon>
      <InputGroupInput
        type="search"
        placeholder={placeholder}
        aria-label={label}
        value={text}
        onChange={(event) => setText(event.target.value)}
      />
    </InputGroup>
  )
}
