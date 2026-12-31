import { QueryCache, QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { RouterProvider } from 'react-router/dom'
import { Toaster } from 'sonner'
import { toApiError } from '@/lib/api'
import { router } from '@/routes/router'

const client: QueryClient = new QueryClient({
  queryCache: new QueryCache({
    // The session ended while a page was open: re-check it, which leads to the sign-in page.
    onError: (error, query) => {
      if (query.queryKey[0] !== 'me' && toApiError(error).status === 401)
        client.resetQueries({ queryKey: ['me'] })
    },
  }),
  defaultOptions: {
    queries: {
      staleTime: 15_000,
      retry: (count, error) => (toApiError(error).status ?? 500) >= 500 && count < 2,
    },
  },
})

export function App() {
  return (
    <QueryClientProvider client={client}>
      <RouterProvider router={router} />
      <Toaster
        position="bottom-right"
        toastOptions={{
          style: { background: 'var(--surface)', color: 'var(--foreground)', borderColor: 'var(--border)' },
        }}
      />
    </QueryClientProvider>
  )
}
