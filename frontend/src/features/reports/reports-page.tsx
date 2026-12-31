import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Download } from 'lucide-react'
import { useState } from 'react'
import { useSearchParams } from 'react-router'
import { toast } from 'sonner'
import { DateRange } from '@/components/shared/data-table'
import { PageHeader } from '@/components/shared/page'
import { EmptyState, ErrorState, PageSkeleton } from '@/components/shared/states'
import { StatusBadge } from '@/components/shared/status-badge'
import { Button } from '@/components/ui/button'
import { Select } from '@/components/ui/input'
import { useRecord } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import { api, download, toApiError } from '@/lib/api'
import { cn } from '@/lib/utils'
import type { Page } from '@/types'
import { date, money, quantity } from '@/utils/format'

type Kind = 'text' | 'number' | 'money' | 'quantity' | 'date' | 'datetime' | 'status'
interface Report extends Page<Record<string, string | number | null>> {
  columns: { key: string; label: string; kind: Kind }[]
}

const numeric = (kind: Kind) => kind === 'number' || kind === 'money' || kind === 'quantity'
function show(value: string | number | null, kind: Kind) {
  if (value === null || value === '') return ''
  const text = String(value)
  if (kind === 'money') return money(text)
  if (kind === 'quantity') return quantity(text)
  if (kind === 'date') return date(text)
  if (kind === 'status') return <StatusBadge status={text} />
  return text
}

export function ReportsPage() {
  const { today } = useSession()
  const [params, setParams] = useSearchParams()
  const [exporting, setExporting] = useState(false)
  const { data: reports, error: listError } =
    useRecord<{ key: string; name: string; dated: boolean }[]>('/reports')
  const current = reports?.find((r) => r.key === params.get('report')) ?? reports?.[0]
  const from = params.get('from') ?? `${today.slice(0, 8)}01`
  const to = params.get('to') ?? today
  const page = params.get('page') ?? '1'
  const range: Record<string, string> = current?.dated ? { from, to } : {}
  const query = useQuery({
    queryKey: ['report', current?.key, range, page],
    queryFn: async ({ signal }) =>
      (await api.get<Report>(`/reports/${current!.key}`, { params: { ...range, page }, signal })).data,
    enabled: current !== undefined,
    placeholderData: keepPreviousData,
  })

  if (listError) return <ErrorState error={listError} />
  if (!reports) return <PageSkeleton />
  if (!current)
    return (
      <EmptyState title="No reports for your role">Ask an organization admin if you need one.</EmptyState>
    )
  const set = (changes: Record<string, string>) =>
    setParams({ report: current.key, ...(current.dated ? { from, to } : {}), ...changes })

  const exportCsv = async () => {
    setExporting(true)
    await download(`/reports/${current.key}/export`, range).catch((e) => toast.error(toApiError(e).message))
    setExporting(false)
  }

  return (
    <>
      <PageHeader
        title="Reports"
        actions={
          <Button variant="outline" onClick={() => void exportCsv()} loading={exporting}>
            <Download aria-hidden /> Export CSV
          </Button>
        }
      />
      <div className="rounded-lg border bg-surface">
        <div className="flex flex-wrap items-center gap-2 border-b p-3">
          <Select
            aria-label="Report"
            className="w-auto font-medium"
            value={current.key}
            onChange={(e) => setParams({ report: e.target.value, from, to })}
          >
            {reports.map((report) => (
              <option key={report.key} value={report.key}>
                {report.name}
              </option>
            ))}
          </Select>
          {current.dated && (
            <DateRange
              from={from}
              to={to}
              onChange={(changes) => Object.values(changes).every(Boolean) && set(changes)}
            />
          )}
        </div>
        {query.isError ? (
          <ErrorState error={query.error} retry={() => void query.refetch()} />
        ) : query.isPending ? (
          <div className="p-4">
            <PageSkeleton />
          </div>
        ) : (
          <div className={cn('overflow-x-auto', query.isPlaceholderData && 'opacity-60')}>
            <table className="w-full text-left">
              <thead>
                <tr className="border-b text-[13px] text-muted-foreground">
                  {query.data.columns.map((column) => (
                    <th
                      key={column.key}
                      className={cn(
                        'px-4 py-2.5 font-medium whitespace-nowrap',
                        numeric(column.kind) && 'text-right',
                      )}
                    >
                      {column.label}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {query.data.data.map((row, index) => (
                  <tr key={index} className="border-b last:border-0">
                    {query.data.columns.map((column) => (
                      <td
                        key={column.key}
                        className={cn('px-4 py-2.5', numeric(column.kind) && 'text-right tabular-nums')}
                      >
                        {show(row[column.key] ?? null, column.kind)}
                      </td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
            {query.data.data.length === 0 && (
              <EmptyState title="Nothing in this period">Choose a wider date range.</EmptyState>
            )}
          </div>
        )}
        {query.data && query.data.meta.last_page > 1 && (
          <footer className="flex items-center justify-between border-t px-4 py-2 text-[13px] text-muted-foreground">
            <span>
              Page {query.data.meta.current_page} of {query.data.meta.last_page}, {query.data.meta.total} rows
            </span>
            <span className="flex gap-1">
              <Button
                variant="ghost"
                size="sm"
                disabled={page === '1'}
                onClick={() => set({ page: String(Number(page) - 1) })}
              >
                Previous
              </Button>
              <Button
                variant="ghost"
                size="sm"
                disabled={Number(page) >= query.data.meta.last_page}
                onClick={() => set({ page: String(Number(page) + 1) })}
              >
                Next
              </Button>
            </span>
          </footer>
        )}
      </div>
    </>
  )
}
