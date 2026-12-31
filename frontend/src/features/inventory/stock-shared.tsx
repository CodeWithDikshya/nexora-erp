import { useMemo } from 'react'
import * as z from 'zod'
import { type Column, DataTable } from '@/components/shared/data-table'
import { FormDialog } from '@/components/shared/form'
import { StatusBadge } from '@/components/shared/status-badge'
import { useAction } from '@/hooks/use-action'
import { useSession } from '@/hooks/use-session'
import type { Named, Product } from '@/types'
import { dateTime, label, quantity } from '@/utils/format'
import { id, optionalText } from '@/utils/schema'

const reasons = ['count_correction', 'opening_stock', 'damaged', 'lost', 'found'].map((value) => ({
  value,
  label: label(value),
}))
const adjustSchema = z.object({
  product_id: id,
  warehouse_id: id,
  quantity_change: z
    .string()
    .trim()
    .regex(/^-?\d{1,7}(\.\d{1,3})?$/, 'Enter a number, such as 5 or -2')
    .refine((v) => /[1-9]/.test(v), 'Cannot be zero'),
  reason: z.string(),
  note: optionalText(500),
})

export function AdjustDialog({
  open,
  onOpenChange,
  product,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
  product?: Product
}) {
  const { send } = useAction()
  return (
    <FormDialog
      open={open}
      onOpenChange={onOpenChange}
      title="Adjust stock"
      description="For opening balances and count corrections. Deliveries and receipts change stock on their own."
      schema={adjustSchema}
      defaults={{
        product_id: product?.id,
        warehouse_id: undefined,
        quantity_change: '',
        reason: 'count_correction',
        note: '',
      }}
      fields={[
        {
          name: 'product_id',
          label: 'Product',
          type: 'entity',
          url: '/products',
          valueLabel: product?.name,
          wide: true,
        },
        { name: 'warehouse_id', label: 'Warehouse', type: 'entity', url: '/warehouses' },
        { name: 'quantity_change', label: 'Change', hint: 'Use a minus sign to take stock out.' },
        { name: 'reason', label: 'Reason', type: 'select', options: reasons },
        { name: 'note', label: 'Note', optional: true },
      ]}
      submitLabel="Adjust stock"
      onSubmit={(values) => send('post', '/stock/adjustments', values, 'Stock adjusted')}
    />
  )
}

interface StockMovement {
  id: number
  type: string
  quantity: string
  balance_after: string
  reference_number: string | null
  created_at: string
  product: { name: string; sku: string; unit: string }
  warehouse: Named
  created_by: string | null
}

const types = ['opening', 'receipt', 'delivery', 'adjustment', 'transfer_in', 'transfer_out'].map(
  (value) => ({ value, label: label(value) }),
)

/** The stock ledger, for one product or for all of them. */
export function MovementTable({ productId }: { productId?: number }) {
  const { timezone } = useSession()
  const columns = useMemo<Column<StockMovement>[]>(
    () => [
      { key: 'created_at', header: 'Time', sortable: true, cell: (r) => dateTime(r.created_at, timezone) },
      ...(productId
        ? []
        : [{ key: 'product', header: 'Product', cell: (r: StockMovement) => r.product.name }]),
      { key: 'type', header: 'Type', cell: (r) => <StatusBadge status={r.type} /> },
      { key: 'reference', header: 'Document', secondary: true, cell: (r) => r.reference_number },
      { key: 'warehouse', header: 'Warehouse', secondary: true, cell: (r) => r.warehouse.name },
      { key: 'by', header: 'By', secondary: true, cell: (r) => r.created_by },
      {
        key: 'quantity',
        header: 'Change',
        align: 'right',
        cell: (r) => (r.quantity.startsWith('-') ? quantity(r.quantity) : `+${quantity(r.quantity)}`),
      },
      { key: 'balance', header: 'Balance', align: 'right', cell: (r) => quantity(r.balance_after) },
    ],
    [timezone, productId],
  )
  return (
    <DataTable
      url="/stock/movements"
      columns={columns}
      params={productId ? { product_id: String(productId) } : undefined}
      searchLabel={productId ? undefined : 'Search product or document'}
      filters={[{ key: 'type', label: 'Type', options: types }]}
      dateRange
      empty={{ title: 'No stock movements yet' }}
    />
  )
}
