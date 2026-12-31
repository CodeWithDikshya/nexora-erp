import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useCallback, useMemo } from 'react'
import { useSearchParams } from 'react-router'
import { api } from '@/lib/api'
import type { Page } from '@/types'

/** Search, filters, sorting and page number, all kept in the address so a view can be shared. */
export function useListParams() {
  const [params, setParams] = useSearchParams()
  const values = useMemo(() => {
    const entries = Object.fromEntries(params)
    delete entries.tab
    return entries
  }, [params])

  const set = useCallback(
    (changes: Record<string, string | null>) =>
      setParams(
        (previous) => {
          const next = new URLSearchParams(previous)
          if (!('page' in changes)) next.delete('page')
          for (const [key, value] of Object.entries(changes)) {
            if (value === null || value === '') next.delete(key)
            else next.set(key, value)
          }
          return next
        },
        { replace: true },
      ),
    [setParams],
  )

  return { values, set }
}

export function useList<T>(url: string, params: Record<string, string> = {}, enabled = true) {
  return useQuery({
    queryKey: ['list', url, params],
    queryFn: async ({ signal }) => (await api.get<Page<T>>(url, { params, signal })).data,
    placeholderData: keepPreviousData,
    enabled,
  })
}

export function useRecord<T>(url: string, enabled = true) {
  return useQuery({
    queryKey: ['record', url],
    queryFn: async ({ signal }) => (await api.get<{ data: T }>(url, { signal })).data.data,
    enabled,
  })
}
