import { useMemo, useState } from 'react'
import * as z from 'zod'
import { type Column, DataTable } from '@/components/shared/data-table'
import { FormDialog } from '@/components/shared/form'
import { PageHeader, Panel } from '@/components/shared/page'
import { EmptyState, ErrorState, PageSkeleton } from '@/components/shared/states'
import { StatusBadge } from '@/components/shared/status-badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Tabs } from '@/components/ui/tabs'
import { useAction } from '@/hooks/use-action'
import { useRecord } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import type { Attendance } from '@/types'
import { date, duration, time } from '@/utils/format'
import { id, isoDate, text } from '@/utils/schema'
import { ClockCard } from './clock-card'

function useColumns(withEmployee: boolean) {
  const { timezone } = useSession()
  return useMemo<Column<Attendance>[]>(
    () => [
      { key: 'work_date', header: 'Date', sortable: true, cell: (r) => date(r.work_date) },
      ...(withEmployee
        ? [{ key: 'employee', header: 'Employee', cell: (r: Attendance) => r.employee?.name }]
        : []),
      {
        key: 'in',
        header: 'In',
        cell: (r) => <span className="tabular-nums">{time(r.check_in_at, timezone)}</span>,
      },
      {
        key: 'out',
        header: 'Out',
        cell: (r) =>
          r.check_out_at ? (
            <span className="tabular-nums">{time(r.check_out_at, timezone)}</span>
          ) : (
            <span className="text-warning">No check-out</span>
          ),
      },
      {
        key: 'late_minutes',
        header: 'Late',
        align: 'right',
        secondary: true,
        cell: (r) => (r.late_minutes ? duration(r.late_minutes) : ''),
      },
      {
        key: 'worked_minutes',
        header: 'Worked',
        align: 'right',
        cell: (r) => (r.worked_minutes ? duration(r.worked_minutes) : ''),
      },
      {
        key: 'overtime',
        header: 'Overtime',
        align: 'right',
        secondary: true,
        cell: (r) => (r.overtime_minutes ? duration(r.overtime_minutes) : ''),
      },
      {
        key: 'note',
        header: 'Note',
        secondary: true,
        cell: (r) => (r.corrected ? `Corrected: ${r.note ?? ''}` : r.note),
      },
    ],
    [timezone, withEmployee],
  )
}

export function AttendancePage() {
  const { can, employee } = useSession()
  const manage = can('attendance.manage')
  return (
    <>
      <PageHeader title="Attendance" />
      <Tabs
        tabs={[
          employee !== null && { key: 'mine', label: 'My attendance', content: <Mine /> },
          manage && { key: 'day', label: 'Day view', content: <DayView /> },
          manage && { key: 'history', label: 'History', content: <History /> },
        ]}
      />
      {!employee && !manage && (
        <EmptyState title="Your login is not linked to an employee record">
          Ask HR to link it so you can check in.
        </EmptyState>
      )}
    </>
  )
}

function Mine() {
  const columns = useColumns(false)
  return (
    <div className="space-y-5">
      <div className="max-w-md">
        <ClockCard />
      </div>
      <DataTable
        url="/attendance/mine"
        columns={columns}
        dateRange
        empty={{ title: 'No attendance yet', hint: 'Check in to start your record.' }}
      />
    </div>
  )
}

function History() {
  return (
    <DataTable
      url="/attendance"
      columns={useColumns(true)}
      searchLabel="Search employees"
      dateRange
      empty={{ title: 'No attendance recorded yet' }}
    />
  )
}

interface Day {
  date: string
  summary: Record<string, number>
  rows: {
    employee_id: number
    employee_code: string
    name: string
    department: string | null
    state: string
    check_in_at: string | null
    check_out_at: string | null
    late_minutes: number
    worked_minutes: number
    corrected: boolean
  }[]
}

const correction = z.object({
  employee_id: id,
  work_date: isoDate,
  check_in: z.string().regex(/^\d{2}:\d{2}$/, 'Enter a time'),
  check_out: z.string().transform((v) => v || null),
  note: text(),
})

function DayView() {
  const { today, timezone } = useSession()
  const { send } = useAction()
  const [day, setDay] = useState(today)
  const [editing, setEditing] = useState<Day['rows'][number] | null>(null)
  const { data, isPending, error, refetch } = useRecord<Day>(`/attendance/daily?date=${day}`)

  return (
    <Panel
      title={date(day)}
      flush
      actions={
        <Input
          type="date"
          aria-label="Day"
          className="w-40"
          max={today}
          value={day}
          onChange={(e) => e.target.value && setDay(e.target.value)}
        />
      }
    >
      {error ? (
        <ErrorState error={error} retry={() => void refetch()} />
      ) : isPending ? (
        <div className="p-4">
          <PageSkeleton />
        </div>
      ) : (
        <>
          <p className="border-b px-4 py-2.5 text-muted-foreground">
            {(data.summary.present ?? 0) + (data.summary.late ?? 0)} present, {data.summary.late ?? 0} of them
            late. {data.summary.on_leave ?? 0} on leave, {data.summary.absent ?? 0} with no record.
          </p>
          <table className="w-full text-left">
            <thead>
              <tr className="border-b text-[13px] text-muted-foreground">
                <th className="px-4 py-2.5 font-medium">Employee</th>
                <th className="hidden px-4 py-2.5 font-medium md:table-cell">Department</th>
                <th className="px-4 py-2.5 font-medium">State</th>
                <th className="px-4 py-2.5 font-medium">In</th>
                <th className="px-4 py-2.5 font-medium">Out</th>
                <th className="hidden px-4 py-2.5 text-right font-medium md:table-cell">Worked</th>
                <th className="px-4 py-2.5">
                  <span className="sr-only">Actions</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {data.rows.map((row) => (
                <tr key={row.employee_id} className="border-b last:border-0">
                  <td className="px-4 py-2">
                    {row.name} <span className="text-muted-foreground">{row.employee_code}</span>
                  </td>
                  <td className="hidden px-4 py-2 md:table-cell">{row.department}</td>
                  <td className="px-4 py-2">
                    <StatusBadge status={row.state} />
                  </td>
                  <td className="px-4 py-2 tabular-nums">{time(row.check_in_at, timezone)}</td>
                  <td className="px-4 py-2 tabular-nums">{time(row.check_out_at, timezone)}</td>
                  <td className="hidden px-4 py-2 text-right tabular-nums md:table-cell">
                    {row.worked_minutes ? duration(row.worked_minutes) : ''}
                  </td>
                  <td className="px-4 py-2 text-right">
                    <Button
                      variant="link"
                      size="link"
                      aria-label={`Correct attendance for ${row.name}`}
                      onClick={() => setEditing(row)}
                    >
                      {row.check_in_at ? 'Correct' : 'Add'}
                    </Button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </>
      )}
      <FormDialog
        key={editing?.employee_id ?? 'closed'}
        open={editing !== null}
        onOpenChange={(open) => !open && setEditing(null)}
        title={`Attendance for ${editing?.name ?? ''}`}
        description={`${date(day)}. The old and new times are kept in the audit log.`}
        schema={correction}
        defaults={{
          employee_id: editing?.employee_id ?? 0,
          work_date: day,
          check_in: time(editing?.check_in_at, timezone),
          check_out: time(editing?.check_out_at, timezone),
          note: '',
        }}
        fields={[
          { name: 'check_in', label: 'Check-in', type: 'time' },
          { name: 'check_out', label: 'Check-out', type: 'time', optional: true },
          { name: 'note', label: 'Reason', wide: true },
        ]}
        submitLabel="Save attendance"
        onSubmit={(values) => send('post', '/attendance/corrections', values, 'Attendance saved')}
      />
    </Panel>
  )
}
