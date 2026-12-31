import { Download, Plus } from 'lucide-react'
import { useState } from 'react'
import { useNavigate, useParams } from 'react-router'
import { toast } from 'sonner'
import * as z from 'zod'
import { Confirm } from '@/components/shared/confirm'
import { type Column, DataTable } from '@/components/shared/data-table'
import { FormDialog } from '@/components/shared/form'
import { Details, PageHeader, Panel } from '@/components/shared/page'
import { ResourceManager } from '@/components/shared/resource-manager'
import { ErrorState, PageSkeleton } from '@/components/shared/states'
import { StatusBadge } from '@/components/shared/status-badge'
import { Button } from '@/components/ui/button'
import { Tabs } from '@/components/ui/tabs'
import { useAction } from '@/hooks/use-action'
import { useRecord } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import { download, toApiError } from '@/lib/api'
import type { Payroll, Payslip } from '@/types'
import { date, duration, money } from '@/utils/format'
import { isoDate, text } from '@/utils/schema'
import { PayrollRules } from './payroll-rules'

const period = (p: { period_start: string; period_end: string }) =>
  `${date(p.period_start)} to ${date(p.period_end)}`

const payrollColumns: Column<Payroll>[] = [
  {
    key: 'number',
    header: 'Payroll',
    sortable: true,
    cell: (r) => <span className="font-medium">{r.number}</span>,
  },
  { key: 'period_start', header: 'Period', sortable: true, cell: period },
  { key: 'employees', header: 'Employees', align: 'right', secondary: true, cell: (r) => r.employee_count },
  { key: 'net_total', header: 'Net pay', align: 'right', sortable: true, cell: (r) => money(r.net_total) },
  { key: 'status', header: 'Status', cell: (r) => <StatusBadge status={r.status} /> },
]

export function PayrollsPage() {
  const { can } = useSession()
  return (
    <>
      <PageHeader title="Payroll" />
      <Tabs
        tabs={[
          { key: 'runs', label: 'Payroll runs', content: <Runs /> },
          { key: 'rules', label: 'Tax and rules', content: <PayrollRules /> },
          can('salaries.manage') && {
            key: 'components',
            label: 'Allowances and deductions',
            content: <Components />,
          },
        ]}
      />
    </>
  )
}

/** The last full calendar month before today, as a starting point for the form. */
function lastMonth(today: string): [string, string] {
  const [year, month] = today.split('-').map(Number) as [number, number]
  const day = (y: number, m: number, d: number) => new Date(Date.UTC(y, m, d)).toISOString().slice(0, 10)
  return [day(year, month - 2, 1), day(year, month - 1, 0)]
}

function Runs() {
  const { can, today } = useSession()
  const { send } = useAction()
  const navigate = useNavigate()
  const [open, setOpen] = useState(false)
  const [start, end] = lastMonth(today)
  return (
    <>
      <DataTable
        url="/payrolls"
        columns={payrollColumns}
        searchLabel="Search payroll number"
        onRowClick={(row) => void navigate(`/payroll/${row.id}`)}
        empty={{ title: 'No payroll yet', hint: 'Set up salaries first, then prepare a month.' }}
        toolbar={
          can('payroll.prepare') && (
            <Button size="sm" className="ml-auto" onClick={() => setOpen(true)}>
              <Plus aria-hidden /> Prepare payroll
            </Button>
          )
        }
      />
      <FormDialog
        open={open}
        onOpenChange={setOpen}
        title="Prepare payroll"
        description="Builds a draft payslip for everyone with a salary, from attendance, approved leave and the rules in force."
        schema={z
          .object({ period_start: isoDate, period_end: isoDate })
          .refine((v) => v.period_end > v.period_start, {
            path: ['period_end'],
            message: 'Must be after the first day',
          })}
        defaults={{ period_start: start, period_end: end }}
        fields={[
          { name: 'period_start', label: 'First day', type: 'date' },
          { name: 'period_end', label: 'Last day', type: 'date' },
        ]}
        submitLabel="Prepare payroll"
        onSubmit={async (values) => {
          const { data } = await send<{ data: Payroll }>('post', '/payrolls', values, 'Draft payroll ready')
          await navigate(`/payroll/${data.id}`)
        }}
      />
    </>
  )
}

const slipColumns: Column<Payslip>[] = [
  {
    key: 'employee',
    header: 'Employee',
    cell: (r) => <span className="font-medium">{r.employee?.name}</span>,
  },
  {
    key: 'days',
    header: 'Paid days',
    align: 'right',
    secondary: true,
    cell: (r) => `${r.calculation.paid_days} of ${r.calculation.working_days}`,
  },
  {
    key: 'gross_pay',
    header: 'Gross',
    align: 'right',
    sortable: true,
    secondary: true,
    cell: (r) => money(r.gross_pay),
  },
  {
    key: 'deductions',
    header: 'Deductions',
    align: 'right',
    secondary: true,
    cell: (r) => money(r.total_deductions),
  },
  { key: 'tax', header: 'Tax', align: 'right', secondary: true, cell: (r) => money(r.tax) },
  { key: 'net_pay', header: 'Net pay', align: 'right', sortable: true, cell: (r) => money(r.net_pay) },
]

export function PayrollPage() {
  const { id } = useParams()
  const { can, currency } = useSession()
  const { send, quick } = useAction()
  const navigate = useNavigate()
  const [confirm, setConfirm] = useState<'approve' | 'mark-paid' | null>(null)
  const { data: payroll, error, refetch } = useRecord<Payroll>(`/payrolls/${id}`)
  if (error) return <ErrorState error={error} retry={() => void refetch()} />
  if (!payroll) return <PageSkeleton />
  const act = (action: string, message: string) =>
    quick('post', `/payrolls/${id}/${action}`, undefined, message)
  const { status } = payroll

  return (
    <>
      <PageHeader
        title={payroll.number}
        badge={<StatusBadge status={status} />}
        description={period(payroll)}
        actions={
          <>
            {status === 'draft' && can('payroll.prepare') && (
              <>
                <Button variant="outline" onClick={() => void act('recalculate', 'Payroll recalculated')}>
                  Recalculate
                </Button>
                <Button onClick={() => void act('submit', 'Sent for approval')}>Send for approval</Button>
              </>
            )}
            {status === 'submitted' && can('payroll.approve') && (
              <>
                <Button variant="outline" onClick={() => void act('send-back', 'Sent back to draft')}>
                  Send back
                </Button>
                <Button onClick={() => setConfirm('approve')}>Approve payroll</Button>
              </>
            )}
            {status === 'approved' && can('payroll.approve') && (
              <Button onClick={() => setConfirm('mark-paid')}>Mark as paid</Button>
            )}
          </>
        }
      />
      <div className="space-y-5">
        <Panel>
          <Details
            columns={3}
            items={[
              [
                'Net pay',
                <strong className="text-base tabular-nums">{money(payroll.net_total, currency)}</strong>,
              ],
              ['Gross pay', <span className="tabular-nums">{money(payroll.gross_total, currency)}</span>],
              [
                'Deductions and tax',
                <span className="tabular-nums">{`${money(payroll.deduction_total)} and ${money(payroll.tax_total)}`}</span>,
              ],
              ['Rules used', payroll.rule_set],
              ['Prepared by', payroll.created_by],
              ['Approved by', payroll.approved_by],
            ]}
          />
        </Panel>
        {can('salaries.manage') && (
          <DataTable
            url={`/payrolls/${id}/payslips`}
            columns={slipColumns}
            searchLabel="Search employees"
            onRowClick={(row) => void navigate(`/payslips/${row.id}`)}
            empty={{ title: 'No payslips' }}
          />
        )}
      </div>
      <Confirm
        open={confirm === 'approve'}
        onOpenChange={(o) => !o && setConfirm(null)}
        title="Approve this payroll?"
        confirmLabel="Approve payroll"
        onConfirm={() => send('post', `/payrolls/${id}/approve`, undefined, 'Payroll approved')}
      >
        {payroll.employee_count} payslips, {money(payroll.net_total, currency)} in total. After approval the
        figures cannot change, and employees can see their payslips.
      </Confirm>
      <Confirm
        open={confirm === 'mark-paid'}
        onOpenChange={(o) => !o && setConfirm(null)}
        title="Mark as paid?"
        confirmLabel="Mark as paid"
        onConfirm={() => send('post', `/payrolls/${id}/mark-paid`, undefined, 'Payroll marked as paid')}
      >
        Do this after the bank transfer has gone through. Nexora does not send the money.
      </Confirm>
    </>
  )
}

const myColumns: Column<Payslip>[] = [
  { key: 'period', header: 'Period', cell: (r) => r.payroll && period(r.payroll) },
  { key: 'gross', header: 'Gross', align: 'right', secondary: true, cell: (r) => money(r.gross_pay) },
  { key: 'net', header: 'Net pay', align: 'right', cell: (r) => money(r.net_pay) },
  { key: 'status', header: 'Status', cell: (r) => r.payroll && <StatusBadge status={r.payroll.status} /> },
]

export function MyPayslipsPage() {
  const navigate = useNavigate()
  return (
    <>
      <PageHeader title="My payslips" />
      <DataTable
        url="/payslips/mine"
        columns={myColumns}
        onRowClick={(row) => void navigate(`/payslips/${row.id}`)}
        empty={{ title: 'No payslips yet', hint: 'They appear here once a payroll is approved.' }}
      />
    </>
  )
}

export function PayslipPage() {
  const { id } = useParams()
  const { currency } = useSession()
  const { data: slip, error } = useRecord<Payslip>(`/payslips/${id}`)
  if (error) return <ErrorState error={error} />
  if (!slip) return <PageSkeleton />
  const c = slip.calculation

  return (
    <>
      <PageHeader
        title={`Payslip for ${slip.employee?.name}`}
        badge={slip.payroll && <StatusBadge status={slip.payroll.status} />}
        description={slip.payroll && `${period(slip.payroll)}, ${slip.payroll.number}`}
        actions={
          <Button
            variant="outline"
            onClick={() =>
              void download(`/payslips/${id}/pdf`).catch((e) => toast.error(toApiError(e).message))
            }
          >
            <Download aria-hidden /> Download PDF
          </Button>
        }
      />
      <div className="grid gap-5 lg:grid-cols-2">
        <Panel title="Pay" flush>
          <table className="w-full">
            <tbody>
              {slip.items?.map((item) => (
                <tr key={item.id} className="border-b">
                  <td className="px-4 py-2.5">{item.name}</td>
                  <td className="px-4 py-2.5 text-right tabular-nums">
                    {item.type === 'earning' ? '' : '−'}
                    {money(item.amount)}
                  </td>
                </tr>
              ))}
              <tr className="font-semibold">
                <td className="px-4 py-3">Net pay</td>
                <td className="px-4 py-3 text-right tabular-nums">{money(slip.net_pay, currency)}</td>
              </tr>
            </tbody>
          </table>
        </Panel>
        <Panel title="How it was worked out">
          <Details
            items={[
              ['Paid days', `${c.paid_days} of ${c.working_days} working days`],
              ['Overtime', duration(c.overtime_minutes)],
              ['Taxable this month', money(c.monthly_taxable, currency)],
              ['Taxable for a year', money(c.annual_taxable, currency)],
              ['Rules', `${c.rule_set.name}, from ${date(c.rule_set.effective_from)}`],
              ['Tax for a year', money(c.annual_tax, currency)],
            ]}
          />
          <table className="mt-4 w-full text-[13px]">
            <caption className="sr-only">Tax by band</caption>
            <thead>
              <tr className="border-b text-left text-muted-foreground">
                <th className="py-1.5 font-medium">Yearly income band</th>
                <th className="py-1.5 text-right font-medium">Rate</th>
                <th className="py-1.5 text-right font-medium">Tax</th>
              </tr>
            </thead>
            <tbody>
              {c.tax_bands.map((band) => (
                <tr key={band.from} className="border-b tabular-nums last:border-0">
                  <td className="py-1.5">
                    {band.to ? `${money(band.from)} to ${money(band.to)}` : `Above ${money(band.from)}`}
                  </td>
                  <td className="py-1.5 text-right">{band.rate}%</td>
                  <td className="py-1.5 text-right">{money(band.tax)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </Panel>
      </div>
    </>
  )
}

interface Component {
  id: number
  name: string
  type: string
  calculation: string
  affects_taxable_income: boolean
  is_active: boolean
}
const componentColumns: Column<Component>[] = [
  { key: 'name', header: 'Name', sortable: true, cell: (r) => r.name },
  { key: 'type', header: 'Type', cell: (r) => (r.type === 'allowance' ? 'Allowance' : 'Deduction') },
  {
    key: 'calculation',
    header: 'Worked out as',
    cell: (r) => (r.calculation === 'fixed' ? 'Fixed amount' : 'Percent of basic'),
  },
  {
    key: 'tax',
    header: 'Tax',
    secondary: true,
    cell: (r) =>
      r.affects_taxable_income
        ? r.type === 'allowance'
          ? 'Taxable'
          : 'Taken before tax'
        : 'No effect on tax',
  },
]
const componentSchema = z.object({
  name: text(120),
  type: z.string(),
  calculation: z.string(),
  affects_taxable_income: z.boolean(),
  is_active: z.boolean(),
})
const nameOf = (r: Component) => r.name

const Components = () => (
  <ResourceManager<Component, typeof componentSchema>
    url="/salary-components"
    noun="component"
    nameOf={nameOf}
    columns={componentColumns}
    schema={componentSchema}
    defaults={(r) => ({
      name: r?.name ?? '',
      type: r?.type ?? 'allowance',
      calculation: r?.calculation ?? 'fixed',
      affects_taxable_income: r?.affects_taxable_income ?? true,
      is_active: r?.is_active ?? true,
    })}
    fields={[
      { name: 'name', label: 'Name', wide: true },
      {
        name: 'type',
        label: 'Type',
        type: 'select',
        options: [
          { value: 'allowance', label: 'Allowance' },
          { value: 'deduction', label: 'Deduction' },
        ],
      },
      {
        name: 'calculation',
        label: 'Worked out as',
        type: 'select',
        options: [
          { value: 'fixed', label: 'Fixed amount' },
          { value: 'percent_of_basic', label: 'Percent of basic' },
        ],
      },
      {
        name: 'affects_taxable_income',
        label: 'Counts for income tax',
        type: 'checkbox',
        hint: 'Adds an allowance to taxable income, or takes a deduction off it.',
        wide: true,
      },
    ]}
    canManage
  />
)
