import { Plus } from 'lucide-react'
import { useMemo, useState } from 'react'
import * as z from 'zod'
import { Confirm } from '@/components/shared/confirm'
import { type Column, DataTable } from '@/components/shared/data-table'
import { FormDialog } from '@/components/shared/form'
import { PageHeader } from '@/components/shared/page'
import { ResourceManager } from '@/components/shared/resource-manager'
import { EmptyState, Skeleton } from '@/components/shared/states'
import { StatusBadge } from '@/components/shared/status-badge'
import { Button } from '@/components/ui/button'
import { Tabs } from '@/components/ui/tabs'
import { useAction } from '@/hooks/use-action'
import { useRecord } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import type { LeaveRequest } from '@/types'
import { date, quantity } from '@/utils/format'
import { id, isoDate, text } from '@/utils/schema'

const statuses = ['pending', 'approved', 'rejected', 'cancelled'].map((value) => ({
  value,
  label: value[0]!.toUpperCase() + value.slice(1),
}))
const period = (r: LeaveRequest) =>
  r.start_date === r.end_date ? date(r.start_date) : `${date(r.start_date)} to ${date(r.end_date)}`

export function LeavePage() {
  const { can, employee } = useSession()
  const manage = can('leave.manage')
  return (
    <>
      <PageHeader title="Leave" />
      <Tabs
        tabs={[
          manage && { key: 'requests', label: 'Requests', content: <Requests /> },
          employee !== null && { key: 'mine', label: 'My leave', content: <Mine /> },
          manage && { key: 'types', label: 'Leave types', content: <LeaveTypes /> },
          manage && { key: 'holidays', label: 'Holidays', content: <Holidays /> },
        ]}
      />
      {!employee && !manage && (
        <EmptyState title="Your login is not linked to an employee record">
          Ask HR to link it so you can request leave.
        </EmptyState>
      )}
    </>
  )
}

const request = z
  .object({ leave_type_id: id, start_date: isoDate, end_date: isoDate, reason: text(500) })
  .refine((v) => v.end_date >= v.start_date, {
    path: ['end_date'],
    message: 'Must be on or after the first day',
  })

interface Balance {
  leave_type_id: number
  name: string
  is_paid: boolean
  entitled_days: string
  used_days: string
  remaining_days: string
}

function Mine() {
  const { today } = useSession()
  const { send } = useAction()
  const [open, setOpen] = useState(false)
  const [cancelling, setCancelling] = useState<LeaveRequest | null>(null)
  const { data: balances } = useRecord<Balance[]>('/leave/balances')
  const columns = useMemo<Column<LeaveRequest>[]>(
    () => [
      { key: 'start_date', header: 'Dates', sortable: true, cell: period },
      { key: 'type', header: 'Type', cell: (r) => r.leave_type?.name },
      { key: 'days', header: 'Working days', align: 'right', cell: (r) => quantity(r.days) },
      { key: 'status', header: 'Status', cell: (r) => <StatusBadge status={r.status} /> },
      { key: 'note', header: 'Reviewer’s note', secondary: true, cell: (r) => r.review_note },
      {
        key: 'actions',
        header: '',
        align: 'right',
        cell: (r) =>
          (r.status === 'pending' || (r.status === 'approved' && r.start_date > today)) && (
            <Button variant="link" size="link" onClick={() => setCancelling(r)}>
              Cancel leave
            </Button>
          ),
      },
    ],
    [today],
  )

  return (
    <>
      <div className="mb-5 flex flex-wrap gap-x-10 gap-y-3 rounded-lg border bg-surface px-4 py-3">
        {balances?.map((item) => (
          <div key={item.leave_type_id}>
            <p className="text-muted-foreground">{item.name}</p>
            <p className="tabular-nums">
              {item.is_paid ? (
                <>
                  <strong className="text-base font-semibold">{quantity(item.remaining_days)}</strong> of{' '}
                  {quantity(item.entitled_days)} days left
                </>
              ) : (
                <>{quantity(item.used_days)} days taken</>
              )}
            </p>
          </div>
        )) ?? <Skeleton className="h-11 w-80" />}
      </div>
      <DataTable
        url="/leave/mine"
        columns={columns}
        empty={{ title: 'No leave requested yet' }}
        toolbar={
          <Button size="sm" className="ml-auto" onClick={() => setOpen(true)}>
            <Plus aria-hidden /> Request leave
          </Button>
        }
      />
      <FormDialog
        open={open}
        onOpenChange={setOpen}
        title="Request leave"
        description="Weekends and holidays in between are not counted."
        schema={request}
        defaults={{ leave_type_id: undefined, start_date: '', end_date: '', reason: '' }}
        fields={[
          { name: 'leave_type_id', label: 'Type of leave', type: 'entity', url: '/leave-types', wide: true },
          { name: 'start_date', label: 'First day', type: 'date' },
          { name: 'end_date', label: 'Last day', type: 'date' },
          { name: 'reason', label: 'Reason', type: 'textarea' },
        ]}
        submitLabel="Send request"
        onSubmit={(values) => send('post', '/leave/requests', values, 'Leave requested')}
      />
      <Confirm
        open={cancelling !== null}
        onOpenChange={(o) => !o && setCancelling(null)}
        title="Cancel this leave?"
        confirmLabel="Cancel leave"
        danger
        onConfirm={() =>
          send('post', `/leave/requests/${cancelling?.id}/cancel`, undefined, 'Leave cancelled')
        }
      >
        {cancelling && `${cancelling.leave_type?.name}, ${period(cancelling)}.`} Approved days go back to your
        balance.
      </Confirm>
    </>
  )
}

function Requests() {
  const { send } = useAction()
  const { employee } = useSession()
  const [review, setReview] = useState<{ request: LeaveRequest; approve: boolean } | null>(null)
  const columns = useMemo<Column<LeaveRequest>[]>(
    () => [
      { key: 'employee', header: 'Employee', cell: (r) => r.employee?.name },
      { key: 'start_date', header: 'Dates', sortable: true, cell: period },
      { key: 'type', header: 'Type', secondary: true, cell: (r) => r.leave_type?.name },
      { key: 'days', header: 'Days', align: 'right', sortable: true, cell: (r) => quantity(r.days) },
      { key: 'reason', header: 'Reason', secondary: true, cell: (r) => r.reason },
      { key: 'status', header: 'Status', cell: (r) => <StatusBadge status={r.status} /> },
      {
        key: 'actions',
        header: '',
        align: 'right',
        cell: (r) =>
          r.status === 'pending' &&
          r.employee?.id !== employee?.id && (
            <span className="inline-flex gap-3">
              <Button variant="link" size="link" onClick={() => setReview({ request: r, approve: true })}>
                Approve
              </Button>
              <Button
                variant="link"
                size="link"
                className="text-danger"
                onClick={() => setReview({ request: r, approve: false })}
              >
                Reject
              </Button>
            </span>
          ),
      },
    ],
    [employee],
  )
  const verb = review?.approve ? 'Approve' : 'Reject'

  return (
    <>
      <DataTable
        url="/leave/requests"
        columns={columns}
        searchLabel="Search employees"
        filters={[{ key: 'status', label: 'Status', options: statuses }]}
        dateRange
        empty={{ title: 'No leave requests yet' }}
      />
      <FormDialog
        key={review ? `${review.request.id}${verb}` : 'closed'}
        open={review !== null}
        onOpenChange={(o) => !o && setReview(null)}
        title={`${verb} leave for ${review?.request.employee?.name ?? ''}?`}
        description={
          review
            ? `${review.request.leave_type?.name}, ${period(review.request)}, ${quantity(review.request.days)} working day(s).`
            : undefined
        }
        schema={z.object({ note: review?.approve ? z.string().max(500) : text(500) })}
        defaults={{ note: '' }}
        fields={[
          {
            name: 'note',
            label: review?.approve ? 'Note to the employee' : 'Why is it rejected?',
            type: 'textarea',
            optional: review?.approve,
          },
        ]}
        submitLabel={`${verb} leave`}
        onSubmit={(values) =>
          send(
            'post',
            `/leave/requests/${review?.request.id}/review`,
            { approve: review?.approve, note: values.note || null },
            review?.approve ? 'Leave approved' : 'Leave rejected',
          )
        }
      />
    </>
  )
}

interface LeaveType {
  id: number
  name: string
  days_per_year: string
  is_paid: boolean
  is_active: boolean
}
const typeColumns: Column<LeaveType>[] = [
  { key: 'name', header: 'Name', sortable: true, cell: (r) => r.name },
  { key: 'days', header: 'Days per year', align: 'right', cell: (r) => quantity(r.days_per_year) },
  { key: 'paid', header: 'Pay', cell: (r) => (r.is_paid ? 'Paid' : 'Unpaid') },
  {
    key: 'active',
    header: 'Status',
    cell: (r) => <StatusBadge status={r.is_active ? 'active' : 'inactive'} />,
  },
]
const typeSchema = z.object({
  name: text(120),
  days_per_year: z.string().regex(/^\d{1,3}(\.\d)?$/, 'Enter days, such as 12 or 7.5'),
  is_paid: z.boolean(),
  is_active: z.boolean(),
})
const nameOf = (r: { name: string }) => r.name

const LeaveTypes = () => (
  <ResourceManager<LeaveType, typeof typeSchema>
    url="/leave-types"
    noun="leave type"
    nameOf={nameOf}
    columns={typeColumns}
    schema={typeSchema}
    defaults={(r) => ({
      name: r?.name ?? '',
      days_per_year: r?.days_per_year ?? '12',
      is_paid: r?.is_paid ?? true,
      is_active: r?.is_active ?? true,
    })}
    fields={[
      { name: 'name', label: 'Name', wide: true },
      {
        name: 'days_per_year',
        label: 'Days per year',
        type: 'decimal',
        hint: 'Applies to balances created from now on.',
      },
      { name: 'is_paid', label: 'Paid leave', type: 'checkbox' },
      { name: 'is_active', label: 'Can be requested', type: 'checkbox' },
    ]}
    canManage
  />
)

interface Holiday {
  id: number
  name: string
  date: string
}
const holidayColumns: Column<Holiday>[] = [
  { key: 'date', header: 'Date', sortable: true, cell: (r) => date(r.date) },
  { key: 'name', header: 'Name', cell: (r) => r.name },
]
const holidaySchema = z.object({ name: text(120), date: isoDate })

const Holidays = () => (
  <ResourceManager<Holiday, typeof holidaySchema>
    url="/holidays"
    noun="holiday"
    nameOf={nameOf}
    columns={holidayColumns}
    schema={holidaySchema}
    defaults={(r) => ({ name: r?.name ?? '', date: r?.date ?? '' })}
    fields={[
      { name: 'name', label: 'Name' },
      { name: 'date', label: 'Date', type: 'date' },
    ]}
    hint="Holidays are left out of leave days and payroll working days."
    canManage
  />
)
