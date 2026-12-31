import { useQuery } from '@tanstack/react-query'
import { api, toApiError } from '@/lib/api'
import type { Me } from '@/types'

export const sessionQuery = {
  queryKey: ['me'],
  queryFn: async () => (await api.get<{ data: Me }>('/auth/me')).data.data,
  staleTime: 5 * 60_000,
  retry: (count: number, error: unknown) => (toApiError(error).status ?? 500) >= 500 && count < 2,
}

export const useMe = () => useQuery(sessionQuery)

/** The signed-in session. Only use it below RequireSession, which guarantees it is loaded. */
export function useSession() {
  const { data } = useMe()
  if (!data) throw new Error('useSession was used outside a signed-in page')
  const { organization } = data
  return {
    user: data.user,
    organizations: data.organizations,
    organization,
    currency: organization?.currency ?? '',
    timezone: organization?.timezone,
    today: organization?.today ?? new Date().toISOString().slice(0, 10),
    employee: organization?.employee ?? null,
    /** Decides what to show. The server decides what is allowed. */
    can: (permission: string) => organization?.permissions.includes(permission) ?? false,
  }
}
