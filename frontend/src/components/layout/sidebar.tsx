import { NavLink } from 'react-router'
import { useSession } from '@/hooks/use-session'
import { cn } from '@/lib/utils'
import { visibleNavigation } from './navigation'

export function Sidebar({ collapsed, onNavigate }: { collapsed?: boolean; onNavigate?: () => void }) {
  const { can, employee, organization, user } = useSession()
  const groups = visibleNavigation(can, employee !== null, organization !== null, user.is_platform_admin)

  return (
    <div className="flex h-full flex-col bg-sidebar text-sidebar-foreground">
      <div className={cn('flex h-14 shrink-0 items-center gap-2.5 px-4', collapsed && 'justify-center px-0')}>
        <img src="/icon.svg" alt="" className="size-7 rounded-md ring-1 ring-white/15" />
        {!collapsed && <span className="text-[15px] font-semibold text-white">Nexora</span>}
      </div>
      <nav aria-label="Main" className="flex-1 space-y-5 overflow-y-auto px-2.5 pt-2 pb-6">
        {groups.map((group) => (
          <div key={group.label}>
            {!collapsed && <p className="mb-1 px-2.5 text-xs text-sidebar-foreground/65">{group.label}</p>}
            <ul className="space-y-px">
              {group.items.map(({ to, label, icon: Icon }) => (
                <li key={to}>
                  <NavLink
                    to={to}
                    end={to === '/' || to === '/platform'}
                    onClick={onNavigate}
                    title={collapsed ? label : undefined}
                    aria-label={collapsed ? label : undefined}
                    className={({ isActive }) =>
                      cn(
                        'flex h-8.5 items-center gap-2.5 rounded-md px-2.5 hover:bg-sidebar-active/70',
                        collapsed && 'justify-center',
                        isActive && 'bg-sidebar-active font-medium text-white',
                      )
                    }
                  >
                    <Icon className="size-4 shrink-0" aria-hidden />
                    {!collapsed && label}
                  </NavLink>
                </li>
              ))}
            </ul>
          </div>
        ))}
      </nav>
    </div>
  )
}
