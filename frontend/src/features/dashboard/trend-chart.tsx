import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { money, monthName } from '@/utils/format'

const short = (value: number) =>
  value >= 100_000
    ? `${(value / 100_000).toFixed(value % 100_000 ? 1 : 0)} lakh`
    : value >= 1000
      ? `${Math.round(value / 1000)}k`
      : String(value)

export default function TrendChart({
  data,
  currency,
}: {
  data: { month: string; revenue: string; expenses: string }[]
  currency: string
}) {
  // Numbers here only set bar heights. The table and tooltip print the exact strings.
  const rows = data.map((row) => ({
    ...row,
    name: monthName(row.month),
    revenueValue: Number(row.revenue),
    expensesValue: Number(row.expenses),
  }))
  const series = [
    { key: 'revenueValue', name: 'Revenue', color: 'var(--chart-in)' },
    { key: 'expensesValue', name: 'Expenses', color: 'var(--chart-out)' },
  ] as const

  return (
    <figure>
      <ul className="mb-3 flex gap-5 text-muted-foreground" aria-hidden>
        {series.map((item) => (
          <li key={item.key} className="flex items-center gap-1.5">
            <span className="size-2.5 rounded-sm" style={{ background: item.color }} /> {item.name}
          </li>
        ))}
      </ul>
      <div className="h-64" aria-hidden>
        <ResponsiveContainer width="100%" height="100%">
          <BarChart
            data={rows}
            barGap={2}
            barCategoryGap="28%"
            margin={{ top: 4, right: 0, bottom: 0, left: 0 }}
          >
            <CartesianGrid vertical={false} stroke="var(--border)" />
            <XAxis
              dataKey="name"
              tickLine={false}
              axisLine={{ stroke: 'var(--input)' }}
              tick={{ fill: 'var(--muted-foreground)', fontSize: 12 }}
            />
            <YAxis
              tickFormatter={short}
              tickLine={false}
              axisLine={false}
              width={58}
              tick={{ fill: 'var(--muted-foreground)', fontSize: 12 }}
            />
            <Tooltip
              cursor={{ fill: 'var(--muted)', opacity: 0.6 }}
              content={({ active, payload }) => {
                const row = payload?.[0]?.payload as (typeof rows)[number] | undefined
                if (!active || !row) return null
                return (
                  <div className="rounded-md border bg-surface px-3 py-2 shadow-lg shadow-black/10">
                    <p className="mb-1 font-medium">{row.name}</p>
                    <p className="tabular-nums">Revenue {money(row.revenue, currency)}</p>
                    <p className="tabular-nums">Expenses {money(row.expenses, currency)}</p>
                  </div>
                )
              }}
            />
            {series.map((item) => (
              <Bar
                key={item.key}
                dataKey={item.key}
                fill={item.color}
                radius={[4, 4, 0, 0]}
                maxBarSize={28}
                isAnimationActive={false}
              />
            ))}
          </BarChart>
        </ResponsiveContainer>
      </div>
      <table className="sr-only">
        <caption>Revenue and expenses by month</caption>
        <thead>
          <tr>
            <th>Month</th>
            <th>Revenue</th>
            <th>Expenses</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.month}>
              <th>{row.name}</th>
              <td>{money(row.revenue, currency)}</td>
              <td>{money(row.expenses, currency)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </figure>
  )
}
