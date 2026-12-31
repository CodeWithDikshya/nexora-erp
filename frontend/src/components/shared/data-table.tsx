import {
  columnVisibilityFeature,
  createColumnHelper,
  rowSortingFeature,
  type SortingState,
  tableFeatures,
  useTable,
} from '@tanstack/react-table'
import { ArrowDown, ArrowUp, ChevronLeft, ChevronRight, ChevronsUpDown, Search } from 'lucide-react'
import { type ReactNode, useEffect, useMemo, useState } from 'react'
import { Button } from '@/components/ui/button'
import { Input, Select } from '@/components/ui/input'
import { useList, useListParams } from '@/hooks/use-list'
import { cn } from '@/lib/utils'
import { EmptyState, ErrorState, Skeleton } from './states'

export interface Column<T> {
  key: string
  header: string
  cell: (row: T) => ReactNode
  sortable?: boolean
  align?: 'right'
  /** Hidden on narrow screens, where only the essential columns fit. */
  secondary?: boolean
}

interface Filter {
  key: string
  label: string
  options: { value: string; label: string }[]
}

interface DataTableProps<T extends { id: number | string }> {
  url: string
  columns: Column<T>[]
  searchLabel?: string
  filters?: Filter[]
  dateRange?: boolean
  empty: { title: string; hint?: string }
  onRowClick?: (row: T) => void
  toolbar?: ReactNode
  params?: Record<string, string>
}

const features = tableFeatures({ rowSortingFeature, columnVisibilityFeature })
const none: never[] = []

/** A server-driven table: the API does the searching, filtering, sorting and paging. */
export function DataTable<T extends { id: number | string }>({
  url,
  columns,
  searchLabel,
  filters = none,
  dateRange,
  empty,
  onRowClick,
  toolbar,
  params,
}: DataTableProps<T>) {
  const { values, set } = useListParams()
  const query = useList<T>(url, { ...values, ...params })
  const sort = values.sort ?? ''
  const sorting: SortingState = sort ? [{ id: sort.replace('-', ''), desc: sort.startsWith('-') }] : []

  const definitions = useMemo(() => {
    const helper = createColumnHelper<typeof features, T>()
    return columns.map((column) =>
      helper.display({
        id: column.key,
        header: column.header,
        enableSorting: column.sortable ?? false,
        cell: ({ row }) => column.cell(row.original),
      }),
    )
  }, [columns])
  const byKey = useMemo(() => new Map(columns.map((column) => [column.key, column])), [columns])

  const table = useTable({
    features,
    columns: definitions,
    data: query.data?.data ?? none,
    getRowId: (row) => String(row.id),
    manualSorting: true,
    state: { sorting },
  })

  const cycle = (key: string) => set({ sort: sort === key ? `-${key}` : sort === `-${key}` ? null : key })
  const meta = query.data?.meta
  const filtered = Boolean(values.search || values.from || values.to || filters.some((f) => values[f.key]))
  const cellClass = (key: string) =>
    cn(
      byKey.get(key)?.align === 'right' && 'text-right tabular-nums',
      byKey.get(key)?.secondary && 'hidden md:table-cell',
    )

  return (
    <div className="rounded-lg border bg-surface">
      {(searchLabel || filters.length > 0 || dateRange || toolbar) && (
        <div className="flex flex-wrap items-center gap-2 border-b p-3">
          {searchLabel && (
            <SearchBox
              label={searchLabel}
              value={values.search ?? ''}
              onChange={(search) => set({ search })}
            />
          )}
          {filters.map((filter) => (
            <Select
              key={filter.key}
              aria-label={filter.label}
              className="w-auto max-w-48"
              value={values[filter.key] ?? ''}
              onChange={(e) => set({ [filter.key]: e.target.value })}
            >
              <option value="">{filter.label}: all</option>
              {filter.options.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </Select>
          ))}
          {dateRange && <DateRange from={values.from ?? ''} to={values.to ?? ''} onChange={set} />}
          {toolbar}
        </div>
      )}

      {query.isError ? (
        <ErrorState error={query.error} retry={() => query.refetch()} />
      ) : (
        <div
          className={cn('overflow-x-auto', query.isPlaceholderData && 'opacity-60 transition-opacity')}
          aria-busy={query.isFetching}
        >
          <table className="w-full text-left">
            <thead>
              {table.getHeaderGroups().map((group) => (
                <tr key={group.id} className="border-b">
                  {group.headers.map((header) => {
                    const column = byKey.get(header.column.id)
                    const direction =
                      sorting[0]?.id === header.column.id
                        ? sorting[0].desc
                          ? 'descending'
                          : 'ascending'
                        : undefined
                    const Icon =
                      direction === 'descending'
                        ? ArrowDown
                        : direction === 'ascending'
                          ? ArrowUp
                          : ChevronsUpDown
                    return (
                      <th
                        key={header.id}
                        scope="col"
                        aria-sort={direction}
                        className={cn(
                          'px-3 py-2.5 text-[13px] font-medium whitespace-nowrap sm:px-4 text-muted-foreground',
                          cellClass(header.column.id),
                        )}
                      >
                        {column?.sortable ? (
                          <button
                            type="button"
                            onClick={() => cycle(column.key)}
                            className={cn(
                              'inline-flex items-center gap-1 hover:text-foreground',
                              direction && 'text-foreground',
                            )}
                          >
                            {column.header}
                            <Icon className={cn('size-3.5', !direction && 'opacity-40')} aria-hidden />
                          </button>
                        ) : (
                          <table.FlexRender header={header} />
                        )}
                      </th>
                    )
                  })}
                </tr>
              ))}
            </thead>
            <tbody>
              {query.isPending
                ? Array.from({ length: 6 }, (_, i) => (
                    <tr key={i} className="border-b last:border-0">
                      {columns.map((column) => (
                        <td
                          key={column.key}
                          className={cn('px-4 py-3', column.secondary && 'hidden md:table-cell')}
                        >
                          <Skeleton className="h-4 w-24" />
                        </td>
                      ))}
                    </tr>
                  ))
                : table.getRowModel().rows.map((row) => (
                    <tr
                      key={row.id}
                      className={cn(
                        'border-b last:border-0',
                        onRowClick && 'cursor-pointer hover:bg-muted/50',
                      )}
                      onClick={onRowClick && (() => onRowClick(row.original))}
                    >
                      {row.getVisibleCells().map((cell, index) => (
                        <td
                          key={cell.id}
                          className={cn(
                            'px-3 py-2.5 sm:px-4',
                            index === 0 && 'whitespace-nowrap',
                            cellClass(cell.column.id),
                          )}
                        >
                          {onRowClick && index === 0 ? (
                            // The whole row reacts to the mouse. This button gives the keyboard the same way in.
                            <button
                              type="button"
                              className="text-left hover:underline"
                              onClick={(event) => {
                                event.stopPropagation()
                                onRowClick(row.original)
                              }}
                            >
                              <table.FlexRender cell={cell} />
                            </button>
                          ) : (
                            <table.FlexRender cell={cell} />
                          )}
                        </td>
                      ))}
                    </tr>
                  ))}
            </tbody>
          </table>
          {query.data?.data.length === 0 && (
            <EmptyState title={filtered ? 'Nothing matches these filters' : empty.title}>
              {filtered ? 'Change or clear the search and filters.' : empty.hint}
            </EmptyState>
          )}
        </div>
      )}

      {meta && meta.total > 0 && (
        <footer className="flex items-center justify-between gap-3 border-t px-4 py-2 text-[13px] text-muted-foreground">
          <span className="tabular-nums">
            {(meta.current_page - 1) * meta.per_page + 1}–
            {Math.min(meta.current_page * meta.per_page, meta.total)} of {meta.total}
          </span>
          <nav aria-label="Pages" className="flex gap-1">
            <Button
              variant="ghost"
              size="sm"
              disabled={meta.current_page <= 1}
              onClick={() => set({ page: String(meta.current_page - 1) })}
            >
              <ChevronLeft aria-hidden /> Previous
            </Button>
            <Button
              variant="ghost"
              size="sm"
              disabled={meta.current_page >= meta.last_page}
              onClick={() => set({ page: String(meta.current_page + 1) })}
            >
              Next <ChevronRight aria-hidden />
            </Button>
          </nav>
        </footer>
      )}
    </div>
  )
}

/** Waits for a pause in typing before asking the server. */
function SearchBox({
  label,
  value,
  onChange,
}: {
  label: string
  value: string
  onChange: (value: string) => void
}) {
  const [text, setText] = useState(value)
  const [applied, setApplied] = useState(value)
  if (value !== applied) {
    setApplied(value)
    setText(value)
  }
  useEffect(() => {
    if (text === applied) return
    const timer = setTimeout(() => {
      setApplied(text)
      onChange(text)
    }, 300)
    return () => clearTimeout(timer)
  }, [text, applied, onChange])

  return (
    <div className="relative w-full sm:w-76">
      <Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" aria-hidden />
      <Input
        type="search"
        className="pl-8"
        aria-label={label}
        placeholder={label}
        value={text}
        onChange={(e) => setText(e.target.value)}
      />
    </div>
  )
}

export function DateRange({
  from,
  to,
  onChange,
}: {
  from: string
  to: string
  onChange: (value: Record<string, string>) => void
}) {
  return (
    <div className="flex items-center gap-1.5">
      <Input
        type="date"
        aria-label="From date"
        className="w-36"
        max={to || undefined}
        value={from}
        onChange={(e) => onChange({ from: e.target.value })}
      />
      <span className="text-muted-foreground">to</span>
      <Input
        type="date"
        aria-label="To date"
        className="w-36"
        min={from || undefined}
        value={to}
        onChange={(e) => onChange({ to: e.target.value })}
      />
    </div>
  )
}
