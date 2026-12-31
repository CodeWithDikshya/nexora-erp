import { useQueryClient } from '@tanstack/react-query'
import { useCallback } from 'react'
import { toast } from 'sonner'
import { api, toApiError } from '@/lib/api'

type Method = 'post' | 'put' | 'delete'

/**
 * Sends a change, then refreshes what is on screen.
 *
 * One change often touches many views (a delivery moves stock, the order and the
 * dashboard), so every active query is refreshed instead of guessing which ones.
 */
export function useAction() {
  const client = useQueryClient()
  const send = useCallback(
    async <T = unknown>(method: Method, url: string, body?: unknown, success?: string): Promise<T> => {
      const response = await api.request<T>({ method, url, data: body })
      if (success) toast.success(success)
      await client.invalidateQueries()
      return response.data
    },
    [client],
  )

  /** For one-click buttons with no dialog to show an error in. */
  const quick = useCallback(
    (method: Method, url: string, body?: unknown, success?: string) =>
      send(method, url, body, success).catch((error) => {
        toast.error(toApiError(error).message)
      }),
    [send],
  )

  return { send, quick }
}
