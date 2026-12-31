import { ArrowLeftRight, SlidersHorizontal } from 'lucide-react'
import { useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router'
import * as z from 'zod'
import { type Column, DataTable } from '@/components/shared/data-table'
import { PageHeader } from '@/components/shared/page'
import { ResourceManager } from '@/components/shared/resource-manager'
import { StatusBadge } from '@/components/shared/status-badge'
import { Button } from '@/components/ui/button'
import { Tabs } from '@/components/ui/tabs'
import { useSession } from '@/hooks/use-session'
import type { Named, Product } from '@/types'
import { quantity } from '@/utils/format'
import { optionalText, text } from '@/utils/schema'
import { isLow } from './product-form'
import { AdjustDialog, MovementTable } from './stock-shared'
import { TransferDialog } from './transfer-dialog'

export function StockPage() {
  const { can } = useSession()
  const manage = can('inventory.manage')
  const [dialog, setDialog] = useState<'adjust' | 'transfer' | null>(null)
  const close = (open: boolean) => !open && setDialog(null)

  return (
    <>
      <PageHeader
        title="Stock"
        actions={
          manage && (
            <>
              <Button variant="outline" onClick={() => setDialog('transfer')}>
                <ArrowLeftRight aria-hidden /> Transfer
              </Button>
              <Button onClick={() => setDialog('adjust')}>
                <SlidersHorizontal aria-hidden /> Adjust stock
              </Button>
            </>
          )
        }
      />
      <Tabs
        tabs={[
          { key: 'levels', label: 'Levels', content: <Levels /> },
          { key: 'movements', label: 'Movements', content: <MovementTable /> },
          { key: 'transfers', label: 'Transfers', content: <Transfers /> },
          { key: 'warehouses', label: 'Warehouses', content: <Warehouses canManage={manage} /> },
        ]}
      />
      <AdjustDialog key={`a${dialog}`} open={dialog === 'adjust'} onOpenChange={close} />
      <TransferDialog open={dialog === 'transfer'} onOpenChange={close} />
    </>
  )
}

const levelColumns: Column<Product>[] = [
  {
    key: 'name',
    header: 'Product',
    sortable: true,
    cell: (r) => <span className="font-medium">{r.name}</span>,
  },
  { key: 'sku', header: 'SKU', sortable: true, secondary: true, cell: (r) => r.sku },
  {
    key: 'on_hand',
    header: 'On hand',
    align: 'right',
    cell: (r) => (
      <span className={isLow(r) ? 'font-semibold text-danger' : undefined}>{quantity(r.on_hand)}</span>
    ),
  },
  { key: 'reserved', header: 'Reserved', align: 'right', cell: (r) => quantity(r.reserved) },
  {
    key: 'reorder',
    header: 'Reorder level',
    align: 'right',
    secondary: true,
    cell: (r) => quantity(r.reorder_level),
  },
  { key: 'unit', header: 'Unit', secondary: true, cell: (r) => r.unit },
]

function Levels() {
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  return (
    <>
      {params.get('low_stock') && (
        <p className="mb-3">
          Showing products at or below their reorder level.{' '}
          <Button variant="link" size="link" onClick={() => setParams({})}>
            Show all
          </Button>
        </p>
      )}
      <DataTable
        url="/products"
        columns={levelColumns}
        searchLabel="Search name or SKU"
        onRowClick={(row) => void navigate(`/inventory/products/${row.id}`)}
        empty={{
          title: 'No products here',
          hint: 'Every product is above its reorder level, or none exist yet.',
        }}
      />
    </>
  )
}

interface Transfer {
  id: number
  number: string
  from_warehouse: Named
  to_warehouse: Named
  items: { id: number; product: { name: string }; quantity: string }[]
  created_by: string | null
}
const transferColumns: Column<Transfer>[] = [
  { key: 'number', header: 'Transfer', cell: (r) => <span className="font-medium">{r.number}</span> },
  { key: 'route', header: 'From and to', cell: (r) => `${r.from_warehouse.name} to ${r.to_warehouse.name}` },
  {
    key: 'items',
    header: 'Items',
    cell: (r) => r.items.map((i) => `${quantity(i.quantity)} × ${i.product.name}`).join(', '),
  },
  { key: 'by', header: 'By', secondary: true, cell: (r) => r.created_by },
]
const Transfers = () => (
  <DataTable
    url="/stock/transfers"
    columns={transferColumns}
    searchLabel="Search transfer number"
    empty={{ title: 'No transfers yet' }}
  />
)

interface Warehouse extends Named {
  code: string
  address: string | null
  is_active: boolean
}
const nameOf = (r: Warehouse) => r.name
const warehouseColumns: Column<Warehouse>[] = [
  { key: 'name', header: 'Name', sortable: true, cell: (r) => <span className="font-medium">{r.name}</span> },
  { key: 'code', header: 'Code', cell: (r) => r.code },
  { key: 'address', header: 'Address', secondary: true, cell: (r) => r.address },
  {
    key: 'status',
    header: 'Status',
    cell: (r) => <StatusBadge status={r.is_active ? 'active' : 'inactive'} />,
  },
]
const warehouseSchema = z.object({
  name: text(120),
  code: text(20).regex(/^[\w-]+$/, 'Letters, numbers and dashes only'),
  address: optionalText(),
  is_active: z.boolean(),
})
const Warehouses = ({ canManage }: { canManage: boolean }) => (
  <ResourceManager<Warehouse, typeof warehouseSchema>
    url="/warehouses"
    noun="warehouse"
    nameOf={nameOf}
    columns={warehouseColumns}
    schema={warehouseSchema}
    defaults={(r) => ({
      name: r?.name ?? '',
      code: r?.code ?? '',
      address: r?.address ?? '',
      is_active: r?.is_active ?? true,
    })}
    fields={[
      { name: 'name', label: 'Name' },
      { name: 'code', label: 'Code' },
      { name: 'address', label: 'Address', optional: true, wide: true },
      { name: 'is_active', label: 'Active', type: 'checkbox' },
    ]}
    canManage={canManage}
  />
)
