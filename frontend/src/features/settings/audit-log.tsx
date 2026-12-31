import { useMemo } from 'react'
import { type Column, DataTable } from '@/components/shared/data-table'
import { PageHeader } from '@/components/shared/page'
import { useSession } from '@/hooks/use-session'
import { dateTime, label } from '@/utils/format'

interface AuditLog {
  id: number
  action: string
  subject_label: string | null
  changes: Record<string, unknown> | null
  created_at: string
  user: string | null
}

const isChange = (value: unknown): value is { from: unknown; to: unknown } =>
  typeof value === 'object' && value !== null && 'from' in value && 'to' in value
const show = (value: unknown): string =>
  value === null || value === undefined || value === ''
    ? 'empty'
    : typeof value === 'object'
      ? JSON.stringify(value)
      : String(value)

export function AuditLogPage() {
  const { timezone } = useSession()
  const columns = useMemo<Column<AuditLog>[]>(
    () => [
      {
        key: 'created_at',
        header: 'Time',
        cell: (r) => <span className="whitespace-nowrap">{dateTime(r.created_at, timezone)}</span>,
      },
      { key: 'user', header: 'Who', cell: (r) => r.user ?? 'System' },
      { key: 'action', header: 'What', cell: (r) => label(r.action) },
      { key: 'subject', header: 'Record', cell: (r) => r.subject_label },
      {
        key: 'changes',
        header: 'Details',
        secondary: true,
        cell: (r) => (
          <ul className="max-w-lg text-[13px] break-words text-muted-foreground">
            {Object.entries(r.changes ?? {}).map(([key, value]) => (
              <li key={key}>
                {label(key)}:{' '}
                {isChange(value) ? `${show(value.from)} changed to ${show(value.to)}` : show(value)}
              </li>
            ))}
          </ul>
        ),
      },
    ],
    [timezone],
  )
  return (
    <>
      <PageHeader
        title="Audit log"
        description="Who changed what, and when. Nobody can edit or delete these records here."
      />
      <DataTable
        url="/audit-logs"
        columns={columns}
        searchLabel="Search action, record or person"
        dateRange
        empty={{ title: 'Nothing recorded yet' }}
      />
    </>
  )
}
