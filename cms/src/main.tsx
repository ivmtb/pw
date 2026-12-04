import { StrictMode } from "react"
import { createRoot } from "react-dom/client"
import { MutationCache, QueryCache, QueryClient, QueryClientProvider } from "@tanstack/react-query"
import { createRouter, RouterProvider } from "@tanstack/react-router"

import "./index.css"
import { ThemeProvider } from "@/components/theme-provider"
import { Toaster } from "@/components/ui/toast"
import { TooltipProvider } from "@/components/ui/tooltip"
import { applyCachedAccent } from "@/lib/accent"
import { ApiError } from "@/lib/api"
import { meQueryOptions } from "@/lib/auth"
import { routeTree } from "./routeTree.gen"

// A 401 anywhere means the session ended: forget the user and go to the login page.
function onError(error: Error) {
  if (error instanceof ApiError && error.status === 401) {
    queryClient.setQueryData(meQueryOptions.queryKey, { authenticated: false, user: null, access: null })
    if (router.state.location.pathname !== "/login") {
      router.navigate({ to: "/login", search: { redirect: router.state.location.href } })
    }
  }
}

const queryClient = new QueryClient({
  queryCache: new QueryCache({ onError }),
  mutationCache: new MutationCache({ onError }),
  defaultOptions: {
    queries: {
      staleTime: 30 * 1000,
      // Client errors (401, 403, 404, 422) won't fix themselves on retry
      retry: (count, error) => !(error instanceof ApiError && error.status < 500) && count < 2,
    },
  },
})

const router = createRouter({
  routeTree,
  context: { queryClient },
  defaultPreload: "intent",
  // Loaders read through Query, so Query decides freshness
  defaultPreloadStaleTime: 0,
  scrollRestoration: true,
})

declare module "@tanstack/react-router" {
  interface Register {
    router: typeof router
  }
  interface StaticDataRouteOption {
    /** Breadcrumb label for the route */
    title?: string
  }
}

// The project accent color from the last visit, before anything renders (lib/accent.ts)
applyCachedAccent()

createRoot(document.getElementById("root")!).render(
  <StrictMode>
    <ThemeProvider>
      <QueryClientProvider client={queryClient}>
        <TooltipProvider>
          <Toaster>
            <RouterProvider router={router} />
          </Toaster>
        </TooltipProvider>
      </QueryClientProvider>
    </ThemeProvider>
  </StrictMode>
)
