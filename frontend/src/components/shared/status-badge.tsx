import { cn } from '@/lib/utils'
import { label } from '@/utils/format'

const tones = {
  good: 'bg-success-soft text-success',
  wait: 'bg-warning-soft text-warning',
  bad: 'bg-danger-soft text-danger',
  active: 'bg-info-soft text-info',
  quiet: 'bg-muted text-muted-foreground',
}

const byStatus: Record<string, keyof typeof tones> = {
  active: 'good',
  approved: 'good',
  paid: 'good',
  received: 'good',
  delivered: 'good',
  present: 'good',
  receipt: 'good',
  opening: 'good',
  transfer_in: 'good',
  pending: 'wait',
  submitted: 'wait',
  partially_paid: 'wait',
  partially_received: 'wait',
  partially_delivered: 'wait',
  late: 'wait',
  on_leave: 'wait',
  adjustment: 'wait',
  rejected: 'bad',
  overdue: 'bad',
  suspended: 'bad',
  absent: 'bad',
  issued: 'active',
  confirmed: 'active',
  ordered: 'active',
  delivery: 'active',
  transfer_out: 'active',
}

export function StatusBadge({ status }: { status: string }) {
  return (
    <span
      className={cn(
        'inline-block rounded px-1.5 py-0.5 text-xs font-medium whitespace-nowrap',
        tones[byStatus[status] ?? 'quiet'],
      )}
    >
      {label(status)}
    </span>
  )
}
