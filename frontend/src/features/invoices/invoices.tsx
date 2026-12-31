import { Download, Plus } from 'lucide-react'
import { useState } from 'react'
import { useNavigate, useParams } from 'react-router'
import { toast } from 'sonner'
import * as z from 'zod'
import { Confirm } from '@/components/shared/confirm'
import { type Column, DataTable } from '@/components/shared/data-table'
import { DocumentLines, Note, PaymentDialog, Payments } from '@/components/shared/document'
import { FormDialog } from '@/components/shared/form'
import { Details, PageHeader, Panel } from '@/components/shared/page'
import { ErrorState, PageSkeleton } from '@/components/shared/states'
import { StatusBadge } from '@/components/shared/status-badge'
import { Button } from '@/components/ui/button'
import { useAction } from '@/hooks/use-action'
import { useRecord } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import { download, toApiError } from '@/lib/api'
import type { Invoice } from '@/types'
import { date, label, money } from '@/utils/format'
import { text } from '@/utils/schema'

const statuses = ['draft', 'issued', 'partially_paid', 'paid', 'void'].map((value) => ({
  value,
  label: label(value),
}))
const Badges = ({ invoice }: { invoice: Invoice }) => (
  <span className="inline-flex gap-1.5">
    <StatusBadge status={invoice.status} />
    {invoice.is_overdue && <StatusBadge status="overdue" />}
  </span>
)
const columns: Column<Invoice>[] = [
  {
    key: 'number',
    header: 'Invoice',
    sortable: true,
    cell: (r) => <span className="font-medium">{r.number ?? 'Draft'}</span>,
  },
  { key: 'customer', header: 'Customer', cell: (r) => r.customer?.name },
  { key: 'issue_date', header: 'Issued', sortable: true, secondary: true, cell: (r) => date(r.issue_date) },
  { key: 'due_date', header: 'Due', sortable: true, secondary: true, cell: (r) => date(r.due_date) },
  { key: 'total', header: 'Total', align: 'right', sortable: true, cell: (r) => money(r.total) },
  {
    key: 'balance',
    header: 'Balance',
    align: 'right',
    secondary: true,
    cell: (r) => (r.status === 'void' ? '' : money(r.balance)),
  },
  { key: 'status', header: 'Status', cell: (r) => <Badges invoice={r} /> },
]

export function InvoicesPage() {
  const { can } = useSession()
  const navigate = useNavigate()
  return (
    <>
      <PageHeader
        title="Invoices"
        actions={
          can('invoices.manage') && (
            <Button onClick={() => void navigate('/invoices/new')}>
              <Plus aria-hidden /> New invoice
            </Button>
          )
        }
      />
      <DataTable
        url="/invoices"
        columns={columns}
        searchLabel="Search invoice or customer"
        filters={[
          { key: 'status', label: 'Status', options: statuses },
          { key: 'overdue', label: 'Due', options: [{ value: '1', label: 'Overdue only' }] },
        ]}
        dateRange
        onRowClick={(row) => void navigate(`/invoices/${row.id}`)}
        empty={{ title: 'No invoices yet', hint: 'Create one here, or from a confirmed sales order.' }}
      />
    </>
  )
}

export function InvoicePage() {
  const { id } = useParams()
  const { can } = useSession()
  const { send } = useAction()
  const navigate = useNavigate()
  const [dialog, setDialog] = useState<'issue' | 'void' | 'pay' | null>(null)
  const { data: invoice, error, refetch } = useRecord<Invoice>(`/invoices/${id}`)
  if (error) return <ErrorState error={error} retry={() => void refetch()} />
  if (!invoice) return <PageSkeleton />
  const { status } = invoice
  const manage = can('invoices.manage')
  const close = (open: boolean) => !open && setDialog(null)

  return (
    <>
      <PageHeader
        title={invoice.number ?? 'Draft invoice'}
        badge={<Badges invoice={invoice} />}
        description={invoice.customer?.name}
        actions={
          <>
            {status === 'issued' && manage && (
              <Button variant="danger" onClick={() => setDialog('void')}>
                Void invoice
              </Button>
            )}
            <Button
              variant="outline"
              onClick={() =>
                void download(`/invoices/${id}/pdf`).catch((e) => toast.error(toApiError(e).message))
              }
            >
              <Download aria-hidden /> Download PDF
            </Button>
            {status === 'draft' && manage && (
              <>
                {!invoice.sales_order_id && (
                  <Button variant="outline" onClick={() => void navigate(`/invoices/${id}/edit`)}>
                    Edit
                  </Button>
                )}
                <Button onClick={() => setDialog('issue')}>Issue invoice</Button>
              </>
            )}
            {['issued', 'partially_paid'].includes(status) && manage && (
              <Button onClick={() => setDialog('pay')}>Record payment</Button>
            )}
          </>
        }
      />
      <div className="space-y-5">
        {invoice.void_reason && <Note>Voided: {invoice.void_reason}</Note>}
        <Panel>
          <Details
            columns={3}
            items={[
              ['Issued', date(invoice.issue_date)],
              ['Due', date(invoice.due_date)],
              ['Sales order', invoice.sales_order?.number],
              ['Bill to', [invoice.customer?.name, invoice.customer?.address].filter(Boolean).join(', ')],
              ['Created by', invoice.created_by],
              ['Notes', invoice.notes],
            ]}
          />
        </Panel>
        <DocumentLines
          lines={invoice.items ?? []}
          totals={invoice}
          extra={
            status === 'void'
              ? []
              : [
                  ['Paid', money(invoice.paid_total)],
                  ['Balance', money(invoice.balance)],
                ]
          }
        />
        <Payments items={invoice.payments ?? []} />
      </div>
      <Confirm
        open={dialog === 'issue'}
        onOpenChange={close}
        title="Issue this invoice?"
        confirmLabel="Issue invoice"
        onConfirm={() => send('post', `/invoices/${id}/issue`, undefined, 'Invoice issued')}
      >
        It gets the next invoice number and can no longer be edited. A mistake after this means voiding it and
        making a new one.
      </Confirm>
      <FormDialog
        key={`v${dialog}`}
        open={dialog === 'void'}
        onOpenChange={close}
        title={`Void ${invoice.number}?`}
        description="The number stays used and the invoice stops counting as revenue."
        schema={z.object({ reason: text(500) })}
        defaults={{ reason: '' }}
        fields={[{ name: 'reason', label: 'Reason', type: 'textarea' }]}
        submitLabel="Void invoice"
        onSubmit={(values) => send('post', `/invoices/${id}/void`, values, 'Invoice voided')}
      />
      <PaymentDialog
        open={dialog === 'pay'}
        onOpenChange={close}
        url={`/invoices/${id}/payments`}
        balance={invoice.balance}
        title="Record payment"
      />
    </>
  )
}
