/**
 * The project's accent color (Core: home page "accent_color", served as theme.accent by
 * GET /api/framework/office/). It is set as --brand on <html>; index.css derives every accent
 * token from it. The last value is kept in localStorage and applied before the first render,
 * so the app doesn't flash the default green while loading (and the login page has it too).
 */

const KEY = "p3.accent"
const HEX = /^#[0-9a-f]{6}$/i

/** Apply Core's accent (null or invalid = the default green) and remember it */
export function applyAccent(color: string | null | undefined) {
  const root = document.documentElement
  if (typeof color === "string" && HEX.test(color)) {
    root.style.setProperty("--brand", color)
    localStorage.setItem(KEY, color)
  } else {
    root.style.removeProperty("--brand")
    localStorage.removeItem(KEY)
  }
}

/** Apply the last known accent; call before rendering */
export function applyCachedAccent() {
  const color = localStorage.getItem(KEY)
  if (color && HEX.test(color)) document.documentElement.style.setProperty("--brand", color)
}
