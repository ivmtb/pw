import type { ReactNode } from "react"

import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs"
import type { Language } from "@/lib/pw"

type Translations = Record<string, string>

/**
 * A multi-language value (`{ default: "…", es: "…" }`, read with `?translations=1`): one tab
 * per website language, each rendering the same control. Languages the website doesn't use
 * keep their stored values. A plain string (no translations loaded) renders one control.
 */
export function MultiLanguage({
  value,
  onChange,
  languages,
  id,
  render,
}: {
  value: unknown
  onChange: (value: unknown) => void
  languages: Language[]
  id: string
  /** The control for one language: its value, setter and DOM id */
  render: (value: string, onChange: (value: string) => void, id: string, language: Language | null) => ReactNode
}) {
  if (typeof value === "string" || value == null || !languages.length) {
    return <>{render(typeof value === "string" ? value : "", (v) => onChange(v), id, null)}</>
  }
  const translations = value as Translations
  const set = (lang: string, text: string) => onChange({ ...translations, [lang]: text })
  if (languages.length === 1) {
    const lang = languages[0]
    return <>{render(translations[lang.name] ?? "", (v) => set(lang.name, v), id, lang)}</>
  }

  return (
    <Tabs defaultValue={languages[0].name} className="gap-2">
      <TabsList className="h-8">
        {languages.map((lang) => (
          <TabsTrigger key={lang.name} value={lang.name} className="px-2 text-xs">
            {lang.title}
            {!translations[lang.name] && <span className="sr-only"> (empty)</span>}
          </TabsTrigger>
        ))}
      </TabsList>
      {languages.map((lang, index) => (
        <TabsContent key={lang.name} value={lang.name}>
          {render(translations[lang.name] ?? "", (v) => set(lang.name, v), index === 0 ? id : `${id}-${lang.name}`, lang)}
        </TabsContent>
      ))}
    </Tabs>
  )
}
