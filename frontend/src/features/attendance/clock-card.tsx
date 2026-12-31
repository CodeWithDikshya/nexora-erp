import { Panel } from '@/components/shared/page'
import { Skeleton } from '@/components/shared/states'
import { Button } from '@/components/ui/button'
import { useAction } from '@/hooks/use-action'
import { useRecord } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import type { Attendance } from '@/types'
import { duration, time } from '@/utils/format'
import { useState } from 'react'

export function ClockCard() {
  const { timezone } = useSession()
  const { quick } = useAction()
  const [busy, setBusy] = useState(false)
  const { data, isPending } = useRecord<{
    state: 'not_checked_in' | 'checked_in' | 'done'
    record: Attendance | null
  }>('/attendance/status')

  const press = async (action: 'check-in' | 'check-out', message: string) => {
    setBusy(true)
    await quick('post', `/attendance/${action}`, undefined, message)
    setBusy(false)
  }

  return (
    <Panel title="My day">
      {isPending || !data ? (
        <Skeleton className="h-16" />
      ) : (
        <div className="flex items-center justify-between gap-4">
          <div>
            {data.state === 'not_checked_in' && <p>You have not checked in today.</p>}
            {data.record && (
              <>
                <p>
                  In at{' '}
                  <strong className="font-semibold tabular-nums">
                    {time(data.record.check_in_at, timezone)}
                  </strong>
                  {data.record.check_out_at && (
                    <>
                      , out at{' '}
                      <strong className="font-semibold tabular-nums">
                        {time(data.record.check_out_at, timezone)}
                      </strong>
                    </>
                  )}
                </p>
                {data.record.late_minutes > 0 && (
                  <p className="text-warning">{duration(data.record.late_minutes)} late</p>
                )}
                {data.state === 'done' && (
                  <p className="text-muted-foreground">Worked {duration(data.record.worked_minutes)}</p>
                )}
              </>
            )}
          </div>
          {data.state === 'not_checked_in' && (
            <Button loading={busy} onClick={() => void press('check-in', 'Checked in')}>
              Check in
            </Button>
          )}
          {data.state === 'checked_in' && (
            <Button variant="outline" loading={busy} onClick={() => void press('check-out', 'Checked out')}>
              Check out
            </Button>
          )}
        </div>
      )}
    </Panel>
  )
}
