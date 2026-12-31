import { Navigate, Outlet, useLocation } from 'react-router'
import { EmptyState, ErrorState, PageSkeleton } from '@/components/shared/states'
import { useMe, useSession } from '@/hooks/use-session'
import { setOrganization, toApiError } from '@/lib/api'

/** Everything below needs a signed-in user. */
export function RequireSession() {
  const { data, error, isPending, refetch } = useMe()
  const location = useLocation()
  if (data) return <Outlet />
  if (isPending)
    return (
      <div className="mx-auto max-w-5xl p-8">
        <PageSkeleton />
      </div>
    )
  if (toApiError(error).status === 401)
    return <Navigate to="/login" replace state={{ from: location.pathname + location.search }} />
  return (
    <ErrorState
      error={error}
      retry={() => {
        setOrganization(null)
        void refetch()
      }}
    />
  )
}

/** A friendly stop for pages a role cannot use. The API enforces the same rule on its own. */
export function RequirePermission({ permission }: { permission: string }) {
  const { can } = useSession()
  return can(permission) ? (
    <Outlet />
  ) : (
    <EmptyState title="You do not have access to this page">
      Ask an organization admin if you need it.
    </EmptyState>
  )
}

export function RequireOrganization() {
  const { organization, user } = useSession()
  if (organization) return <Outlet />
  if (user.is_platform_admin) return <Navigate to="/platform" replace />
  return (
    <EmptyState title="You are not a member of an active organization">
      Ask an organization admin to add you.
    </EmptyState>
  )
}

export function RequirePlatformAdmin() {
  const { user } = useSession()
  return user.is_platform_admin ? <Outlet /> : <Navigate to="/" replace />
}
