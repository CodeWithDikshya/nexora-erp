import { Plus } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { Confirm } from '@/components/shared/confirm'
import { type Column, DataTable } from '@/components/shared/data-table'
import { DocumentLines, Movements, QuantityDialog } from '@/components/shared/document'
import { Details, PageHeader, Panel } from '@/components/shared/page'
import { ErrorState, PageSkeleton } from '@/components/shared/states'
import { StatusBadge } from '@/components/shared/status-badge'
import { Button } from '@/components/ui/button'
import { useAction } from '@/hooks/use-action'
import { useRecord } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import type { DocumentLine, Invoice, SalesOrder } from '@/types'
import { date, label, money } from '@/utils/format'

const statuses = ['draft', 'confirmed', 'partially_delivered', 'delivered', 'cancelled'].map((value) => ({
  value,
  label: label(value),
}))
const columns: Column<SalesOrder>[] = [
  {
    key: 'number',
    header: 'Order',
    sortable: true,
    cell: (r) => <span className="font-medium">{r.number}</span>,
  },
  { key: 'customer', header: 'Customer', cell: (r) => r.customer?.name },
  { key: 'order_date', header: 'Date', sortable: true, secondary: true, cell: (r) => date(r.order_date) },
  { key: 'total', header: 'Total', align: 'right', sortable: true, cell: (r) => money(r.total) },
  { key: 'status', header: 'Status', cell: (r) => <StatusBadge status={r.status} /> },
]

export function SalesOrdersPage() {
  const { can } = useSession()
  const navigate = useNavigate()
  return (
    <>
      <PageHeader
        title="Sales orders"
        actions={
          can('sales.manage') && (
            <Button onClick={() => void navigate('/sales-orders/new')}>
              <Plus aria-hidden /> New order
            </Button>
          )
        }
      />
      <DataTable
        url="/sales-orders"
        columns={columns}
        searchLabel="Search order or customer"
        filters={[{ key: 'status', label: 'Status', options: statuses }]}
        dateRange
        onRowClick={(row) => void navigate(`/sales-orders/${row.id}`)}
        empty={{ title: 'No sales orders yet', hint: 'Create an order to reserve stock for a customer.' }}
      />
    </>
  )
}

const delivered = (line: DocumentLine) => line.delivered_quantity ?? '0'

export function SalesOrderPage() {
  const { id } = useParams()
  const { can } = useSession()
  const { send, quick } = useAction()
  const navigate = useNavigate()
  const [dialog, setDialog] = useState<'deliver' | 'cancel' | null>(null)
  const { data: order, error, refetch } = useRecord<SalesOrder>(`/sales-orders/${id}`)
  if (error) return <ErrorState error={error} retry={() => void refetch()} />
  if (!order) return <PageSkeleton />
  const { status } = order
  const close = (open: boolean) => !open && setDialog(null)
  const invoice = order.invoices?.find((item) => item.status !== 'void')

  const createInvoice = async () => {
    const result = (await quick(
      'post',
      `/sales-orders/${id}/invoice`,
      undefined,
      'Draft invoice created',
    )) as { data: Invoice } | undefined
    if (result) await navigate(`/invoices/${result.data.id}`)
  }

  return (
    <>
      <PageHeader
        title={order.number}
        badge={<StatusBadge status={status} />}
        description={order.customer?.name}
        actions={
          <>
            {['draft', 'confirmed'].includes(status) && can('sales.manage') && (
              <Button variant="danger" onClick={() => setDialog('cancel')}>
                Cancel order
              </Button>
            )}
            {status === 'draft' && can('sales.manage') && (
              <>
                <Button variant="outline" onClick={() => void navigate(`/sales-orders/${id}/edit`)}>
                  Edit
                </Button>
                <Button
                  onClick={() =>
                    void quick(
                      'post',
                      `/sales-orders/${id}/confirm`,
                      undefined,
                      'Order confirmed, stock reserved',
                    )
                  }
                >
                  Confirm order
                </Button>
              </>
            )}
            {!['draft', 'cancelled'].includes(status) && !invoice && can('invoices.manage') && (
              <Button variant="outline" onClick={() => void createInvoice()}>
                Create invoice
              </Button>
            )}
            {['confirmed', 'partially_delivered'].includes(status) && can('sales.deliver') && (
              <Button onClick={() => setDialog('deliver')}>Deliver goods</Button>
            )}
          </>
        }
      />
      <div className="space-y-5">
        <Panel>
          <Details
            columns={3}
            items={[
              ['Order date', date(order.order_date)],
              ['From warehouse', order.warehouse?.name],
              ['Created by', order.created_by],
              [
                'Invoice',
                invoice && can('invoices.view') ? (
                  <Link className="text-primary hover:underline" to={`/invoices/${invoice.id}`}>
                    {invoice.number ?? 'Draft invoice'}
                  </Link>
                ) : (
                  invoice?.number
                ),
              ],
              ['Notes', order.notes],
            ]}
          />
        </Panel>
        <DocumentLines
          lines={order.items ?? []}
          totals={order}
          done={{ label: 'Delivered', of: delivered }}
        />
        <Movements title="Deliveries" items={order.deliveries ?? []} empty="Nothing delivered yet" />
      </div>
      <QuantityDialog
        open={dialog === 'deliver'}
        onOpenChange={close}
        title="Deliver goods"
        description="Stock goes down by what you enter here."
        submitLabel="Deliver goods"
        success="Delivery recorded"
        url={`/sales-orders/${id}/deliveries`}
        lineKey="sales_order_item_id"
        lines={order.items ?? []}
        done={delivered}
      />
      <Confirm
        open={dialog === 'cancel'}
        onOpenChange={close}
        title={`Cancel ${order.number}?`}
        confirmLabel="Cancel order"
        danger
        onConfirm={() => send('post', `/sales-orders/${id}/cancel`, undefined, 'Order cancelled')}
      >
        Reserved stock is released. A cancelled order cannot be reopened.
      </Confirm>
    </>
  )
}
