import type { ReactNode } from 'react'
import { useMemo, useState } from 'react'
import * as z from 'zod'
import { FormDialog } from '@/components/shared/form'
import { Panel } from '@/components/shared/page'
import { EmptyState } from '@/components/shared/states'
import { Button } from '@/components/ui/button'
import { Dialog } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { useAction } from '@/hooks/use-action'
import { useSession } from '@/hooks/use-session'
import { toApiError } from '@/lib/api'
import type { DocumentLine, Movement, Payment } from '@/types'
import { isGreater, subtract } from '@/utils/decimal'
import { date, dateTime, label, money, quantity } from '@/utils/format'
import { isoDate, positiveAmount } from '@/utils/schema'

interface Totals {
  subtotal: string
  discount_total: string
  tax_total: string
  total: string
}

/** Priced lines and totals, shared by purchase orders, sales orders and invoices. */
export function DocumentLines({
  lines,
  totals,
  done,
  extra,
}: {
  lines: DocumentLine[]
  totals: Totals
  done?: { label: string; of: (line: DocumentLine) => string }
  extra?: [string, string][]
}) {
  const { currency } = useSession()
  const rows: [string, string][] = [
    ['Subtotal', money(totals.subtotal)],
    ...(totals.discount_total !== '0.00'
      ? ([['Discount', `−${money(totals.discount_total)}`]] as [string, string][])
      : []),
    ['Tax', money(totals.tax_total)],
  ]
  return (
    <Panel title="Items" flush>
      <table className="w-full text-left">
        <thead>
          <tr className="border-b text-[13px] text-muted-foreground">
            <th className="px-4 py-2.5 font-medium">Item</th>
            <th className="px-4 py-2.5 text-right font-medium">Quantity</th>
            {done && <th className="px-4 py-2.5 text-right font-medium">{done.label}</th>}
            <th className="hidden px-4 py-2.5 text-right font-medium sm:table-cell">Unit price</th>
            <th className="hidden px-4 py-2.5 text-right font-medium md:table-cell">Discount</th>
            <th className="hidden px-4 py-2.5 text-right font-medium md:table-cell">Tax</th>
            <th className="px-4 py-2.5 text-right font-medium">Total</th>
          </tr>
        </thead>
        <tbody>
          {lines.map((line) => (
            <tr key={line.id} className="border-b tabular-nums">
              <td className="px-4 py-2.5">
                {line.description} <span className="text-muted-foreground">{line.sku}</span>
              </td>
              <td className="px-4 py-2.5 text-right whitespace-nowrap">
                {quantity(line.quantity)} {line.unit}
              </td>
              {done && <td className="px-4 py-2.5 text-right">{quantity(done.of(line))}</td>}
              <td className="hidden px-4 py-2.5 text-right sm:table-cell">{money(line.unit_price)}</td>
              <td className="hidden px-4 py-2.5 text-right md:table-cell">
                {line.discount_amount === '0.00' ? '' : money(line.discount_amount)}
              </td>
              <td className="hidden px-4 py-2.5 text-right md:table-cell">{money(line.tax_amount)}</td>
              <td className="px-4 py-2.5 text-right">{money(line.line_total)}</td>
            </tr>
          ))}
        </tbody>
      </table>
      <TotalsList rows={rows} total={money(totals.total, currency)} extra={extra} />
    </Panel>
  )
}

export function TotalsList({
  rows,
  total,
  extra = [],
}: {
  rows: [string, string][]
  total: string
  extra?: [string, string][]
}) {
  return (
    <dl className="ml-auto grid w-full max-w-xs grid-cols-2 gap-y-1 px-4 py-3 tabular-nums">
      {rows.map(([name, value]) => (
        <TotalRow key={name} name={name} value={value} />
      ))}
      <TotalRow name="Total" value={total} strong />
      {extra.map(([name, value]) => (
        <TotalRow key={name} name={name} value={value} />
      ))}
    </dl>
  )
}

function TotalRow({ name, value, strong }: { name: string; value: string; strong?: boolean }) {
  const className = strong ? 'border-t pt-1.5 text-base font-semibold' : ''
  return (
    <>
      <dt className={className || 'text-muted-foreground'}>{name}</dt>
      <dd className={`text-right ${className}`}>{value}</dd>
    </>
  )
}

export function Movements({ title, items, empty }: { title: string; items: Movement[]; empty: string }) {
  const { timezone } = useSession()
  return (
    <Panel title={title} flush>
      {items.length === 0 ? (
        <EmptyState title={empty} />
      ) : (
        <ul>
          {items.map((item) => (
            <li key={item.id} className="border-b px-4 py-2.5 last:border-0">
              <p>
                <span className="font-medium">{item.number}</span>{' '}
                <span className="text-muted-foreground">
                  {dateTime(item.created_at, timezone)}, {item.created_by}
                </span>
              </p>
              <p className="text-muted-foreground">
                {item.items.map((line) => `${quantity(line.quantity)} × ${line.description}`).join(', ')}
              </p>
              {item.note && <p>{item.note}</p>}
            </li>
          ))}
        </ul>
      )}
    </Panel>
  )
}

export function Payments({ items }: { items: Payment[] }) {
  return (
    <Panel title="Payments" flush>
      {items.length === 0 ? (
        <EmptyState title="No payments yet" />
      ) : (
        <ul>
          {items.map((item) => (
            <li key={item.id} className="flex justify-between gap-3 border-b px-4 py-2.5 last:border-0">
              <span>
                {date(item.paid_on)}{' '}
                <span className="text-muted-foreground">
                  {label(item.method)}
                  {item.reference && `, ${item.reference}`}, {item.number}
                </span>
              </span>
              <span className="tabular-nums">{money(item.amount)}</span>
            </li>
          ))}
        </ul>
      )}
    </Panel>
  )
}

const methods = ['bank_transfer', 'cash', 'cheque', 'card', 'wallet'].map((value) => ({
  value,
  label: label(value),
}))

export function PaymentDialog({
  open,
  onOpenChange,
  url,
  balance,
  title,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
  url: string
  balance: string
  title: string
}) {
  const { today, currency } = useSession()
  const { send } = useAction()
  // One key per opened form: sending it twice records one payment.
  const key = useMemo(() => (open ? crypto.randomUUID() : ''), [open])
  return (
    <FormDialog
      key={key}
      open={open}
      onOpenChange={onOpenChange}
      title={title}
      description={`${money(balance, currency)} is outstanding.`}
      schema={z.object({
        amount: positiveAmount.refine((v) => !isGreater(v, balance), `At most ${money(balance)}`),
        paid_on: isoDate,
        method: z.string(),
        reference: z.string().max(120),
      })}
      defaults={{ amount: balance, paid_on: today, method: 'bank_transfer', reference: '' }}
      fields={[
        { name: 'amount', label: 'Amount', type: 'decimal' },
        { name: 'paid_on', label: 'Date', type: 'date' },
        { name: 'method', label: 'Method', type: 'select', options: methods },
        { name: 'reference', label: 'Reference', optional: true, hint: 'Cheque or transfer number' },
      ]}
      submitLabel="Record payment"
      onSubmit={(values) =>
        send(
          'post',
          url,
          { ...values, reference: values.reference || null, request_key: key },
          'Payment recorded',
        )
      }
    />
  )
}

interface QuantityDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  title: string
  description: string
  submitLabel: string
  success: string
  url: string
  lineKey: 'purchase_order_item_id' | 'sales_order_item_id'
  lines: DocumentLine[]
  done: (line: DocumentLine) => string
}

/** Receive or deliver: one quantity per line, starting at everything still open. */
export function QuantityDialog({ open, onOpenChange, title, description, ...form }: QuantityDialogProps) {
  return (
    <Dialog open={open} onOpenChange={onOpenChange} title={title} description={description}>
      <QuantityForm {...form} onDone={() => onOpenChange(false)} />
    </Dialog>
  )
}

function QuantityForm({
  submitLabel,
  success,
  url,
  lineKey,
  lines,
  done,
  onDone,
}: Omit<QuantityDialogProps, 'open' | 'onOpenChange' | 'title' | 'description'> & { onDone: () => void }) {
  const { send } = useAction()
  const openLines = useMemo(
    () =>
      lines
        .map((line) => ({ line, left: subtract(line.quantity, done(line), 3) }))
        .filter(({ left }) => /[1-9]/.test(left)),
    [lines, done],
  )
  const [requestKey] = useState(() => crypto.randomUUID())
  const [values, setValues] = useState<Record<number, string>>(() =>
    Object.fromEntries(openLines.map(({ line, left }) => [line.id, quantity(left).replace(/,/g, '')])),
  )
  const [note, setNote] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  const submit = async () => {
    const bad = openLines.find(
      ({ line, left }) =>
        !/^\d{0,7}(\.\d{1,3})?$/.test(values[line.id] ?? '') || isGreater(values[line.id] || '0', left),
    )
    if (bad) return setError(`Enter 0 to ${quantity(bad.left)} for ${bad.line.description}.`)
    const items = openLines
      .map(({ line }) => ({ [lineKey]: line.id, quantity: values[line.id] || '0' }))
      .filter((item) => /[1-9]/.test(String(item.quantity)))
    if (items.length === 0) return setError('Enter a quantity for at least one item.')
    setBusy(true)
    try {
      await send('post', url, { request_key: requestKey, note: note || null, items }, success)
      onDone()
    } catch (e) {
      setError(toApiError(e).message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <form
      className="space-y-4"
      onSubmit={(e) => {
        e.preventDefault()
        void submit()
      }}
    >
      <ul className="divide-y rounded-md border">
        {openLines.map(({ line, left }) => (
          <li key={line.id} className="flex items-center justify-between gap-3 px-3 py-2">
            <label htmlFor={`line-${line.id}`} className="min-w-0">
              {line.description}{' '}
              <span className="text-muted-foreground">
                {quantity(left)} {line.unit} open
              </span>
            </label>
            <Input
              id={`line-${line.id}`}
              className="w-28 text-right"
              inputMode="decimal"
              value={values[line.id] ?? ''}
              onChange={(e) => setValues({ ...values, [line.id]: e.target.value })}
            />
          </li>
        ))}
      </ul>
      <label className="block space-y-1.5">
        <span className="font-medium">
          Note <span className="font-normal text-muted-foreground">(optional)</span>
        </span>
        <Input value={note} maxLength={500} onChange={(e) => setNote(e.target.value)} />
      </label>
      {error && (
        <p role="alert" className="rounded-md bg-danger-soft px-3 py-2 text-danger">
          {error}
        </p>
      )}
      <div className="flex justify-end">
        <Button type="submit" loading={busy}>
          {submitLabel}
        </Button>
      </div>
    </form>
  )
}

export function Note({ children }: { children: ReactNode }) {
  return <p className="rounded-md border bg-surface px-4 py-3">{children}</p>
}
