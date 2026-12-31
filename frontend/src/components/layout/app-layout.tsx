import { useQueryClient } from '@tanstack/react-query'
import {
  Building2,
  Check,
  ChevronDown,
  ChevronRight,
  KeyRound,
  LogOut,
  Menu as MenuIcon,
  Moon,
  PanelLeft,
  Sun,
  UserRound,
} from 'lucide-react'
import { Dialog } from 'radix-ui'
import { Suspense, useEffect, useState } from 'react'
import { Link, Outlet, useLocation, useMatches, useNavigate } from 'react-router'
import { PageSkeleton } from '@/components/shared/states'
import { Button } from '@/components/ui/button'
import { Menu, MenuItem, MenuSeparator } from '@/components/ui/menu'
import { useSession } from '@/hooks/use-session'
import { useTheme } from '@/hooks/use-theme'
import { api, setOrganization } from '@/lib/api'
import { storage } from '@/lib/storage'
import { cn } from '@/lib/utils'
import { GlobalSearch } from './global-search'
import { Notifications } from './notifications'
import { Sidebar } from './sidebar'

export function AppLayout() {
  const [collapsed, setCollapsed] = useState(() => storage.get('sidebar') === 'collapsed')
  const [drawer, setDrawer] = useState(false)
  const { organization } = useSession()
  const { pathname } = useLocation()

  const toggleSidebar = () => {
    storage.set('sidebar', collapsed ? null : 'collapsed')
    setCollapsed(!collapsed)
  }

  return (
    <div className="flex min-h-dvh">
      <a
        href="#content"
        className="sr-only z-50 rounded bg-surface px-3 py-2 focus:not-sr-only focus:fixed focus:top-2 focus:left-2"
      >
        Skip to content
      </a>
      <aside
        className={cn(
          'sticky top-0 hidden h-dvh shrink-0 transition-[width] duration-150 lg:block',
          collapsed ? 'w-15' : 'w-58',
        )}
      >
        <Sidebar collapsed={collapsed} />
      </aside>

      <Dialog.Root open={drawer} onOpenChange={setDrawer}>
        <Dialog.Portal>
          <Dialog.Overlay className="fixed inset-0 z-40 bg-black/45 lg:hidden" />
          <Dialog.Content aria-describedby={undefined} className="fixed inset-y-0 left-0 z-50 w-64 lg:hidden">
            <Dialog.Title className="sr-only">Menu</Dialog.Title>
            <Sidebar onNavigate={() => setDrawer(false)} />
          </Dialog.Content>
        </Dialog.Portal>
      </Dialog.Root>

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-30 flex h-14 items-center gap-2 border-b bg-surface px-3 sm:px-5">
          <Button
            variant="ghost"
            size="icon"
            className="lg:hidden"
            aria-label="Open menu"
            onClick={() => setDrawer(true)}
          >
            <MenuIcon />
          </Button>
          <Button
            variant="ghost"
            size="icon"
            className="hidden lg:inline-flex"
            aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
            aria-expanded={!collapsed}
            onClick={toggleSidebar}
          >
            <PanelLeft />
          </Button>
          <OrganizationSwitcher />
          <div className="flex-1" />
          {organization && <GlobalSearch />}
          {organization && <Notifications />}
          <UserMenu />
        </header>
        <main id="content" className="mx-auto w-full max-w-7xl flex-1 px-4 py-5 sm:px-6">
          <Breadcrumbs />
          {/* A new key per page and organization drops the last page's local state. */}
          <Suspense key={`${organization?.id}${pathname}`} fallback={<PageSkeleton />}>
            <Outlet />
          </Suspense>
        </main>
      </div>
    </div>
  )
}

function Breadcrumbs() {
  const crumbs = useMatches().flatMap((match) => {
    const handle = match.handle as { crumbs?: [string, string?][] } | undefined
    return handle?.crumbs ?? []
  })
  const last = crumbs.at(-1)?.[0]
  useEffect(() => {
    document.title = last ? `${last} | Nexora ERP` : 'Nexora ERP'
  }, [last])
  if (crumbs.length < 2) return null

  return (
    <nav aria-label="Breadcrumb" className="mb-2">
      <ol className="flex flex-wrap items-center gap-1 text-[13px] text-muted-foreground">
        {crumbs.map(([text, to], index) => (
          <li key={text} className="flex items-center gap-1">
            {index > 0 && <ChevronRight className="size-3.5" aria-hidden />}
            {to ? (
              <Link to={to} className="hover:text-foreground hover:underline">
                {text}
              </Link>
            ) : (
              <span aria-current={index === crumbs.length - 1 ? 'page' : undefined}>{text}</span>
            )}
          </li>
        ))}
      </ol>
    </nav>
  )
}

function OrganizationSwitcher() {
  const { organizations, organization } = useSession()
  const client = useQueryClient()
  const navigate = useNavigate()
  if (!organization) return <span className="px-2 font-medium">Platform administration</span>
  const name = (
    <>
      <Building2 className="size-4 shrink-0 text-muted-foreground" aria-hidden />
      <span className="truncate font-medium">{organization.name}</span>
    </>
  )
  if (organizations.length < 2) return <span className="flex min-w-0 items-center gap-2 px-2">{name}</span>

  const choose = async (id: number) => {
    if (id === organization.id) return
    setOrganization(id)
    await navigate('/')
    // Nothing loaded for the last organization may stay on screen.
    client.removeQueries({ predicate: (query) => query.queryKey[0] !== 'me' })
    await client.invalidateQueries({ queryKey: ['me'] })
  }

  return (
    <Menu
      align="start"
      trigger={
        <Button
          variant="ghost"
          className="min-w-0 shrink px-2"
          aria-label={`Organization: ${organization.name}. Switch organization`}
        >
          {name}
          <ChevronDown className="text-muted-foreground" aria-hidden />
        </Button>
      }
    >
      {organizations.map((item) => (
        <MenuItem key={item.id} onSelect={() => void choose(item.id)} className="justify-between gap-6">
          {item.name}
          {item.id === organization.id && <Check className="text-primary" aria-label="Current" />}
        </MenuItem>
      ))}
    </Menu>
  )
}

function UserMenu() {
  const { user, employee } = useSession()
  const { dark, toggle } = useTheme()
  const client = useQueryClient()
  const navigate = useNavigate()
  const initials = user.name
    .split(' ')
    .map((part) => part[0])
    .slice(0, 2)
    .join('')

  const signOut = async () => {
    await api.post('/auth/logout').catch(() => undefined)
    setOrganization(null)
    client.clear()
    await navigate('/login')
  }

  return (
    <Menu
      trigger={
        <button
          type="button"
          aria-label={`Account menu for ${user.name}`}
          className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary text-[13px] font-semibold text-primary-foreground"
        >
          {initials}
        </button>
      }
    >
      <div className="px-2.5 py-1.5">
        <p className="font-medium">{user.name}</p>
        <p className="text-[13px] text-muted-foreground">{user.email}</p>
      </div>
      <MenuSeparator />
      {employee && (
        <MenuItem onSelect={() => void navigate('/my/profile')}>
          <UserRound aria-hidden /> My profile
        </MenuItem>
      )}
      <MenuItem onSelect={() => void navigate('/my/password')}>
        <KeyRound aria-hidden /> Change password
      </MenuItem>
      <MenuItem
        onSelect={(event) => {
          event.preventDefault()
          toggle()
        }}
      >
        {dark ? <Sun aria-hidden /> : <Moon aria-hidden />} {dark ? 'Light theme' : 'Dark theme'}
      </MenuItem>
      <MenuSeparator />
      <MenuItem onSelect={() => void signOut()}>
        <LogOut aria-hidden /> Sign out
      </MenuItem>
    </Menu>
  )
}
