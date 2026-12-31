import { Plus } from 'lucide-react'
import { useState } from 'react'
import { useNavigate, useParams } from 'react-router'
import { Confirm } from '@/components/shared/confirm'
import { type Column, DataTable } from '@/components/shared/data-table'
import {
  DocumentLines,
  Movements,
  PaymentDialog,
  Payments,
  QuantityDialog,
} from '@/components/shared/document'
import { Details, PageHeader, Panel } from '@/components/shared/page'
import { ErrorState, PageSkeleton } from '@/components/shared/states'
import { StatusBadge } from '@/components/shared/status-badge'
import { Button } from '@/components/ui/button'
import { useAction } from '@/hooks/use-action'
import { useRecord } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import type { DocumentLine, PurchaseOrder } from '@/types'
import { isPositive, subtract } from '@/utils/decimal'
import { date, label, money } from '@/utils/format'

const statuses = [
  'draft',
  'submitted',
  'approved',
  'partially_received',
  'received',
  'rejected',
  'cancelled',
].map((value) => ({ value, label: label(value) }))
const columns: Column<PurchaseOrder>[] = [
  {
    key: 'number',
    header: 'Order',
    sortable: true,
    cell: (r) => <span className="font-medium">{r.number}</span>,
  },
  { key: 'supplier', header: 'Supplier', cell: (r) => r.supplier?.name },
  { key: 'order_date', header: 'Date', sortable: true, secondary: true, cell: (r) => date(r.order_date) },
  { key: 'total', header: 'Total', align: 'right', sortable: true, cell: (r) => money(r.total) },
  { key: 'status', header: 'Status', cell: (r) => <StatusBadge status={r.status} /> },
]

export function PurchaseOrdersPage() {
  const { can } = useSession()
  const navigate = useNavigate()
  return (
    <>
      <PageHeader
        title="Purchase orders"
        actions={
          can('purchases.create') && (
            <Button onClick={() => void navigate('/purchase-orders/new')}>
              <Plus aria-hidden /> New order
            </Button>
          )
        }
      />
      <DataTable
        url="/purchase-orders"
        columns={columns}
        searchLabel="Search order or supplier"
        filters={[{ key: 'status', label: 'Status', options: statuses }]}
        dateRange
        onRowClick={(row) => void navigate(`/purchase-orders/${row.id}`)}
        empty={{ title: 'No purchase orders yet', hint: 'Order from a supplier to bring stock in.' }}
      />
    </>
  )
}

const received = (line: DocumentLine) => line.received_quantity ?? '0'

export function PurchaseOrderPage() {
  const { id } = useParams()
  const { can } = useSession()
  const { send, quick } = useAction()
  const navigate = useNavigate()
  const [dialog, setDialog] = useState<'receive' | 'pay' | 'cancel' | 'approve' | null>(null)
  const { data: order, error, refetch } = useRecord<PurchaseOrder>(`/purchase-orders/${id}`)
  if (error) return <ErrorState error={error} retry={() => void refetch()} />
  if (!order) return <PageSkeleton />
  const { status } = order
  const owed = subtract(order.received_value, order.paid_total)
  const close = (open: boolean) => !open && setDialog(null)

  return (
    <>
      <PageHeader
        title={order.number}
        badge={<StatusBadge status={status} />}
        description={order.supplier?.name}
        actions={
          <>
            {['draft', 'submitted', 'approved', 'rejected'].includes(status) && can('purchases.create') && (
              <Button variant="danger" onClick={() => setDialog('cancel')}>
                Cancel order
              </Button>
            )}
            {['draft', 'rejected'].includes(status) && can('purchases.create') && (
              <Button variant="outline" onClick={() => void navigate(`/purchase-orders/${id}/edit`)}>
                Edit
              </Button>
            )}
            {status === 'draft' && can('purchases.create') && (
              <Button
                onClick={() =>
                  void quick('post', `/purchase-orders/${id}/submit`, undefined, 'Sent for approval')
                }
              >
                Send for approval
              </Button>
            )}
            {status === 'submitted' && can('purchases.approve') && (
              <>
                <Button
                  variant="outline"
                  onClick={() =>
                    void quick('post', `/purchase-orders/${id}/reject`, undefined, 'Order rejected')
                  }
                >
                  Reject
                </Button>
                <Button onClick={() => setDialog('approve')}>Approve order</Button>
              </>
            )}
            {isPositive(owed) && can('purchases.pay') && (
              <Button variant="outline" onClick={() => setDialog('pay')}>
                Record payment
              </Button>
            )}
            {['approved', 'partially_received'].includes(status) && can('purchases.receive') && (
              <Button onClick={() => setDialog('receive')}>Receive goods</Button>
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
              ['Expected', date(order.expected_date)],
              ['Deliver to', order.warehouse?.name],
              ['Created by', order.created_by],
              ['Approved by', order.approved_by],
              ['Notes', order.notes],
            ]}
          />
        </Panel>
        <DocumentLines
          lines={order.items ?? []}
          totals={order}
          done={{ label: 'Received', of: received }}
          extra={[
            ['Received so far', money(order.received_value)],
            ['Paid', money(order.paid_total)],
            ['Still to pay', money(owed)],
          ]}
        />
        <div className="grid gap-5 lg:grid-cols-2">
          <Movements title="Goods received" items={order.receipts ?? []} empty="Nothing received yet" />
          <Payments items={order.payments ?? []} />
        </div>
      </div>
      <QuantityDialog
        open={dialog === 'receive'}
        onOpenChange={close}
        title="Receive goods"
        description="Stock goes up by what you enter here."
        submitLabel="Receive goods"
        success="Goods received"
        url={`/purchase-orders/${id}/receipts`}
        lineKey="purchase_order_item_id"
        lines={order.items ?? []}
        done={received}
      />
      <PaymentDialog
        open={dialog === 'pay'}
        onOpenChange={close}
        url={`/purchase-orders/${id}/payments`}
        balance={owed}
        title={`Pay ${order.supplier?.name}`}
      />
      <Confirm
        open={dialog === 'approve'}
        onOpenChange={close}
        title={`Approve ${order.number}?`}
        confirmLabel="Approve order"
        onConfirm={() => send('post', `/purchase-orders/${id}/approve`, undefined, 'Order approved')}
      >
        {order.supplier?.name}, {money(order.total)} in total. After this, goods can be received.
      </Confirm>
      <Confirm
        open={dialog === 'cancel'}
        onOpenChange={close}
        title={`Cancel ${order.number}?`}
        confirmLabel="Cancel order"
        danger
        onConfirm={() => send('post', `/purchase-orders/${id}/cancel`, undefined, 'Order cancelled')}
      >
        A cancelled order cannot be reopened.
      </Confirm>
    </>
  )
}
