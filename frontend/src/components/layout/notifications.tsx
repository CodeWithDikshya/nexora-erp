import { useQuery } from '@tanstack/react-query'
import { Bell } from 'lucide-react'
import { Popover } from 'radix-ui'
import { useState } from 'react'
import { useNavigate } from 'react-router'
import { EmptyState } from '@/components/shared/states'
import { Button } from '@/components/ui/button'
import { useAction } from '@/hooks/use-action'
import { useSession } from '@/hooks/use-session'
import { api } from '@/lib/api'
import { cn } from '@/lib/utils'
import { dateTime } from '@/utils/format'

interface Notice {
  id: string
  title: string
  body: string
  link: string
  read_at: string | null
  created_at: string
}

export function Notifications() {
  const [open, setOpen] = useState(false)
  const { timezone } = useSession()
  const { quick } = useAction()
  const navigate = useNavigate()
  const { data } = useQuery({
    queryKey: ['notifications'],
    queryFn: async () => (await api.get<{ data: Notice[]; unread: number }>('/notifications')).data,
    refetchInterval: 30_000,
  })
  const unread = data?.unread ?? 0

  return (
    <Popover.Root open={open} onOpenChange={setOpen}>
      <Popover.Trigger asChild>
        <Button
          variant="ghost"
          size="icon"
          className="relative"
          aria-label={unread ? `Notifications, ${unread} unread` : 'Notifications'}
        >
          <Bell />
          {unread > 0 && (
            <span className="absolute top-1 right-1 min-w-4 rounded-full bg-danger px-1 text-[10px] leading-4 font-semibold text-surface">
              {unread > 99 ? '99+' : unread}
            </span>
          )}
        </Button>
      </Popover.Trigger>
      <Popover.Portal>
        <Popover.Content
          align="end"
          sideOffset={6}
          className="z-50 w-[min(24rem,calc(100vw-1.5rem))] rounded-lg border bg-surface shadow-lg shadow-black/10"
        >
          <header className="flex h-11 items-center justify-between border-b px-4">
            <h2 className="font-semibold">Notifications</h2>
            {unread > 0 && (
              <Button variant="link" size="link" onClick={() => quick('post', '/notifications/read-all')}>
                Mark all as read
              </Button>
            )}
          </header>
          <ul className="max-h-96 overflow-y-auto">
            {data?.data.map((notice) => (
              <li key={notice.id} className="border-b last:border-0">
                <button
                  type="button"
                  className="flex w-full gap-3 px-4 py-3 text-left hover:bg-muted/60"
                  onClick={() => {
                    setOpen(false)
                    if (!notice.read_at) void quick('post', `/notifications/${notice.id}/read`)
                    void navigate(notice.link)
                  }}
                >
                  <span
                    className={cn(
                      'mt-1.5 size-2 shrink-0 rounded-full',
                      notice.read_at ? 'bg-transparent' : 'bg-primary',
                    )}
                    aria-hidden
                  />
                  <span>
                    <span className={cn('block', !notice.read_at && 'font-medium')}>
                      {notice.title}
                      {!notice.read_at && <span className="sr-only"> (unread)</span>}
                    </span>
                    <span className="block text-muted-foreground">{notice.body}</span>
                    <span className="block text-xs text-muted-foreground">
                      {dateTime(notice.created_at, timezone)}
                    </span>
                  </span>
                </button>
              </li>
            ))}
          </ul>
          {data?.data.length === 0 && (
            <EmptyState title="Nothing new">Approvals, payments and low stock show up here.</EmptyState>
          )}
        </Popover.Content>
      </Popover.Portal>
    </Popover.Root>
  )
}
