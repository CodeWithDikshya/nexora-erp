import { useQuery } from '@tanstack/react-query'
import { lazy, type ReactNode, Suspense } from 'react'
import { Link } from 'react-router'
import { DateRange } from '@/components/shared/data-table'
import { PageHeader, Panel } from '@/components/shared/page'
import { EmptyState, ErrorState, PageSkeleton, Skeleton } from '@/components/shared/states'
import { useListParams } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import { api } from '@/lib/api'
import { cn } from '@/lib/utils'
import { date, money, quantity } from '@/utils/format'
import { ClockCard } from '../attendance/clock-card'

// The chart library is large, so the figures show first and the chart follows.
const TrendChart = lazy(() => import('./trend-chart'))

interface Dashboard {
  from: string
  to: string
  currency: string
  employees?: number
  customers?: number
  suppliers?: number
  products?: number
  pending_purchase_orders?: number
  low_stock_count?: number
  low_stock?: {
    id: number
    name: string
    sku: string
    unit: string
    on_hand: string
    reorder_level: string
  }[]
  attendance?: { staff: number; present: number; late: number; on_leave: number; not_in: number }
  revenue?: string
  expenses?: string
  receivables?: string
  overdue?: string
  trend?: { month: string; revenue: string; expenses: string }[]
  transactions?: {
    id: number
    number: string
    direction: 'in' | 'out'
    amount: string
    paid_on: string
    for: string
    document: string
  }[]
}

export function DashboardPage() {
  const { values, set } = useListParams()
  const { user, employee } = useSession()
  const range: Record<string, string> = {}
  if (values.from) range.from = values.from
  if (values.to) range.to = values.to
  const query = useQuery({
    queryKey: ['dashboard', range],
    queryFn: async () => (await api.get<{ data: Dashboard }>('/dashboard', { params: range })).data.data,
  })

  if (query.isPending) return <PageSkeleton />
  if (query.isError) return <ErrorState error={query.error} retry={() => query.refetch()} />
  const data = query.data
  const counts: [string, number | undefined, string][] = [
    ['Employees', data.employees, '/employees'],
    ['Customers', data.customers, '/customers'],
    ['Suppliers', data.suppliers, '/suppliers'],
    ['Products', data.products, '/inventory/products'],
    ['Open purchase orders', data.pending_purchase_orders, '/purchase-orders'],
    ['Low-stock products', data.low_stock_count, '/inventory/stock?low_stock=1'],
  ]
  const shown = counts.filter((item): item is [string, number, string] => item[1] !== undefined)

  return (
    <>
      <PageHeader
        title={`Hello, ${user.name.split(' ')[0]}`}
        description={data.revenue !== undefined ? `${date(data.from)} to ${date(data.to)}` : undefined}
        actions={data.revenue !== undefined && <DateRange from={data.from} to={data.to} onChange={set} />}
      />

      <div className="space-y-5">
        {data.revenue !== undefined && (
          <section
            aria-label="Money"
            className="grid rounded-lg border bg-surface sm:grid-cols-2 lg:grid-cols-4 lg:divide-x"
          >
            <Figure label="Revenue, before tax" value={money(data.revenue, data.currency)} />
            <Figure label="Expenses" value={money(data.expenses, data.currency)} />
            <Figure
              label="Owed by customers"
              value={money(data.receivables, data.currency)}
              to="/invoices?status=issued"
            />
            <Figure
              label="Overdue"
              value={money(data.overdue, data.currency)}
              to="/invoices?overdue=1"
              alert={data.overdue !== '0.00'}
            />
          </section>
        )}

        {shown.length > 0 && (
          <section
            aria-label="Totals"
            className="flex flex-wrap gap-x-8 gap-y-2 rounded-lg border bg-surface px-4 py-3"
          >
            {shown.map(([name, value, to]) => (
              <Link key={name} to={to} className="group flex items-baseline gap-2">
                <span className="text-base font-semibold tabular-nums">{value.toLocaleString('en-IN')}</span>
                <span className="text-muted-foreground group-hover:text-foreground group-hover:underline">
                  {name}
                </span>
              </Link>
            ))}
          </section>
        )}

        <div className="grid gap-5 lg:grid-cols-3">
          {data.trend && (
            <Panel title="Revenue and expenses by month" className="lg:col-span-2">
              <Suspense fallback={<Skeleton className="h-72" />}>
                <TrendChart data={data.trend} currency={data.currency} />
              </Suspense>
            </Panel>
          )}
          {(employee || data.attendance) && (
            <div className="space-y-5">
              {employee && <ClockCard />}
              {data.attendance && <AttendancePanel data={data.attendance} />}
            </div>
          )}
          {data.transactions && (
            <Panel title="Recent transactions" flush className="lg:col-span-2">
              {data.transactions.length === 0 ? (
                <EmptyState title="No payments yet" />
              ) : (
                <table className="w-full text-left">
                  <thead className="sr-only">
                    <tr>
                      <th>Paid by or to</th>
                      <th>Date</th>
                      <th>Amount</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.transactions.map((item) => (
                      <tr key={item.id} className="border-b last:border-0">
                        <td className="px-4 py-2.5">
                          {item.for} <span className="text-muted-foreground">{item.document}</span>
                        </td>
                        <td className="hidden px-4 py-2.5 text-muted-foreground sm:table-cell">
                          {date(item.paid_on)}
                        </td>
                        <td className="px-4 py-2.5 text-right whitespace-nowrap tabular-nums">
                          {item.direction === 'in' ? '+' : '−'}
                          {money(item.amount)}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </Panel>
          )}
          {data.low_stock && (
            <Panel
              title="Low stock"
              flush
              actions={
                <Link to="/inventory/stock?low_stock=1" className="text-primary hover:underline">
                  See all
                </Link>
              }
            >
              {data.low_stock.length === 0 ? (
                <EmptyState title="Every product is above its reorder level" />
              ) : (
                <ul>
                  {data.low_stock.map((item) => (
                    <li key={item.id} className="border-b last:border-0">
                      <Link
                        to={`/inventory/products/${item.id}`}
                        className="flex justify-between gap-3 px-4 py-2.5 hover:bg-muted/50"
                      >
                        <span className="min-w-0 truncate">{item.name}</span>
                        <span className="shrink-0 text-muted-foreground tabular-nums">
                          <strong className="font-semibold text-danger">{quantity(item.on_hand)}</strong> of{' '}
                          {quantity(item.reorder_level)} {item.unit}
                        </span>
                      </Link>
                    </li>
                  ))}
                </ul>
              )}
            </Panel>
          )}
        </div>
      </div>
    </>
  )
}

function Figure({ label, value, to, alert }: { label: string; value: string; to?: string; alert?: boolean }) {
  const content = (
    <>
      <span className="block text-muted-foreground">{label}</span>
      <span
        className={cn('mt-1 block text-xl font-semibold tracking-tight tabular-nums', alert && 'text-danger')}
      >
        {value}
      </span>
    </>
  )
  const className = 'block border-b px-4 py-3.5 last:border-b-0 lg:border-b-0'
  return to ? (
    <Link to={to} className={cn(className, 'hover:bg-muted/50')}>
      {content}
    </Link>
  ) : (
    <div className={className}>{content}</div>
  )
}

function AttendancePanel({ data }: { data: NonNullable<Dashboard['attendance']> }) {
  const rows: [string, number, ReactNode?][] = [
    ['Present', data.present, data.late > 0 && <span className="text-warning"> ({data.late} late)</span>],
    ['On leave', data.on_leave],
    ['Not in yet', data.not_in],
  ]
  return (
    <Panel
      title="Attendance today"
      actions={
        <Link to="/attendance?tab=day" className="text-primary hover:underline">
          See who
        </Link>
      }
    >
      <ul className="space-y-3">
        {rows.map(([name, value, extra]) => (
          <li key={name}>
            <div className="mb-1 flex justify-between">
              <span>
                {name}
                {extra}
              </span>
              <span className="tabular-nums">
                {value} <span className="text-muted-foreground">of {data.staff}</span>
              </span>
            </div>
            <div className="h-1.5 rounded-sm bg-muted" aria-hidden>
              <div
                className="h-full rounded-sm bg-primary"
                style={{ width: `${data.staff ? Math.min(100, (value / data.staff) * 100) : 0}%` }}
              />
            </div>
          </li>
        ))}
      </ul>
    </Panel>
  )
}
