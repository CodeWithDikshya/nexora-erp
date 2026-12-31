import { Plus } from 'lucide-react'
import { useState } from 'react'
import { useNavigate } from 'react-router'
import * as z from 'zod'
import { type Column, DataTable } from '@/components/shared/data-table'
import { FormDialog } from '@/components/shared/form'
import { PageHeader } from '@/components/shared/page'
import { ResourceManager } from '@/components/shared/resource-manager'
import { StatusBadge } from '@/components/shared/status-badge'
import { Button } from '@/components/ui/button'
import { Tabs } from '@/components/ui/tabs'
import { useAction } from '@/hooks/use-action'
import { useList } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import type { Named, Product } from '@/types'
import { money, quantity } from '@/utils/format'
import { optionalText, text } from '@/utils/schema'
import { isLow, productDefaults, productFields, productSchema } from './product-form'

const columns: Column<Product>[] = [
  {
    key: 'name',
    header: 'Product',
    sortable: true,
    cell: (r) => <span className="font-medium">{r.name}</span>,
  },
  { key: 'sku', header: 'SKU', sortable: true, secondary: true, cell: (r) => r.sku },
  { key: 'category', header: 'Category', secondary: true, cell: (r) => r.category?.name },
  {
    key: 'selling_price',
    header: 'Price',
    align: 'right',
    sortable: true,
    cell: (r) => money(r.selling_price),
  },
  {
    key: 'on_hand',
    header: 'On hand',
    align: 'right',
    cell: (r) => (
      <span className={isLow(r) ? 'font-semibold text-danger' : undefined}>
        {quantity(r.on_hand)} {r.unit}
        {isLow(r) && <span className="sr-only"> (low)</span>}
      </span>
    ),
  },
  {
    key: 'status',
    header: 'Status',
    secondary: true,
    cell: (r) => <StatusBadge status={r.is_active ? 'active' : 'inactive'} />,
  },
]

export function ProductsPage() {
  const { can } = useSession()
  return (
    <>
      <PageHeader title="Products" />
      <Tabs
        tabs={[
          { key: 'products', label: 'Products', content: <ProductList /> },
          {
            key: 'categories',
            label: 'Categories',
            content: <Categories canManage={can('inventory.manage')} />,
          },
        ]}
      />
    </>
  )
}

function ProductList() {
  const { can } = useSession()
  const { send } = useAction()
  const navigate = useNavigate()
  const [open, setOpen] = useState(false)
  const categories = useList<Named>('/product-categories', { per_page: '100' })
  return (
    <>
      <DataTable
        url="/products"
        columns={columns}
        searchLabel="Search name or SKU"
        filters={[
          {
            key: 'product_category_id',
            label: 'Category',
            options: categories.data?.data.map((c) => ({ value: String(c.id), label: c.name })) ?? [],
          },
          { key: 'low_stock', label: 'Stock', options: [{ value: '1', label: 'Low only' }] },
        ]}
        onRowClick={(row) => void navigate(`/inventory/products/${row.id}`)}
        empty={{ title: 'No products yet', hint: 'Add a product, then record its opening stock.' }}
        toolbar={
          can('inventory.manage') && (
            <Button size="sm" className="ml-auto" onClick={() => setOpen(true)}>
              <Plus aria-hidden /> Add product
            </Button>
          )
        }
      />
      <FormDialog
        open={open}
        onOpenChange={setOpen}
        title="Add product"
        schema={productSchema}
        defaults={productDefaults(null)}
        fields={productFields(null)}
        submitLabel="Add product"
        onSubmit={async (values) => {
          const { data } = await send<{ data: Product }>('post', '/products', values, 'Product added')
          await navigate(`/inventory/products/${data.id}`)
        }}
      />
    </>
  )
}

interface Category extends Named {
  description: string | null
  products_count: number
}
const nameOf = (r: Category) => r.name
const categoryColumns: Column<Category>[] = [
  { key: 'name', header: 'Name', sortable: true, cell: (r) => <span className="font-medium">{r.name}</span> },
  { key: 'description', header: 'Description', secondary: true, cell: (r) => r.description },
  { key: 'count', header: 'Products', align: 'right', cell: (r) => r.products_count },
]
const categorySchema = z.object({ name: text(120), description: optionalText() })
const Categories = ({ canManage }: { canManage: boolean }) => (
  <ResourceManager<Category, typeof categorySchema>
    url="/product-categories"
    noun="category"
    nameOf={nameOf}
    columns={categoryColumns}
    searchLabel="Search categories"
    schema={categorySchema}
    defaults={(r) => ({ name: r?.name ?? '', description: r?.description ?? '' })}
    fields={[
      { name: 'name', label: 'Name', wide: true },
      { name: 'description', label: 'Description', optional: true, wide: true },
    ]}
    canManage={canManage}
  />
)
