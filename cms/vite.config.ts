import { resolve } from "node:path"
import tailwindcss from "@tailwindcss/vite"
import { tanstackRouter } from "@tanstack/router-plugin/vite"
import react from "@vitejs/plugin-react"
import { defineConfig, loadEnv } from "vite"

// https://vite.dev/config/
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, import.meta.dirname, "")
  // Dev: requests to /api/ are proxied to Core, so the browser sees one origin and no CORS
  // setup is needed. Production: VITE_API_URL points at Core (see README.md).
  const coreUrl = env.CMS_CORE_URL || "https://pw.ddev.site"
  // Inside DDEV the dev server is reached through the DDEV router on https://cms.<project>.ddev.site
  // (additional hostname in .ddev/config.cms.yaml, routed to port 5174 by Traefik)
  const ddevHost = process.env.DDEV_HOSTNAME?.split(",").find((host) => host.startsWith("cms."))

  return {
    plugins: [
      tanstackRouter({ target: "react", autoCodeSplitting: true }),
      react(),
      tailwindcss(),
    ],
    resolve: {
      alias: {
        "@": resolve(import.meta.dirname, "./src"),
      },
    },
    server: {
      host: "0.0.0.0",
      port: 5174,
      strictPort: true,
      allowedHosts: ddevHost ? [ddevHost] : undefined,
      hmr: ddevHost ? { host: ddevHost, clientPort: 443, protocol: "wss" } : undefined,
      proxy: {
        "/api/": { target: coreUrl, changeOrigin: true, secure: false },
      },
    },
  }
})
