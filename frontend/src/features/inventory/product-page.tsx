import { useQuery } from '@tanstack/react-query'
import { SlidersHorizontal } from 'lucide-react'
import { useEffect, useMemo, useState } from 'react'
import { useNavigate, useParams } from 'react-router'
import * as z from 'zod'
import { Confirm } from '@/components/shared/confirm'
import { FormDialog } from '@/components/shared/form'
import { Details, PageHeader, Panel } from '@/components/shared/page'
import { EmptyState, ErrorState, PageSkeleton } from '@/components/shared/states'
import { StatusBadge } from '@/components/shared/status-badge'
import { Button } from '@/components/ui/button'
import { useAction } from '@/hooks/use-action'
import { useRecord } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import { api } from '@/lib/api'
import type { Product } from '@/types'
import { money, quantity } from '@/utils/format'
import { productDefaults, productFields, productSchema } from './product-form'
import { AdjustDialog, MovementTable } from './stock-shared'

/** Images are private, so they are fetched with the session instead of from a public link. */
function ProductImage({ product }: { product: Product }) {
  const { data } = useQuery({
    queryKey: ['record', 'product-image', product.id],
    queryFn: async () =>
      (await api.get<Blob>(`/products/${product.id}/image`, { responseType: 'blob' })).data,
    enabled: product.has_image,
  })
  const [url, setUrl] = useState<string | null>(null)
  useEffect(() => {
    if (!data) return
    const next = URL.createObjectURL(data)
    setUrl(next)
    return () => URL.revokeObjectURL(next)
  }, [data])
  return url ? (
    <img src={url} alt={product.name} className="max-h-56 w-full rounded-md border object-contain" />
  ) : (
    <p className="text-muted-foreground">No image yet.</p>
  )
}

const imageSchema = z.object({
  image: z
    .instanceof(File, { message: 'Choose an image' })
    .refine((f) => f.size <= 2 * 1024 * 1024, 'The image is larger than 2 MB'),
})

export function ProductPage() {
  const { id } = useParams()
  const { can, currency } = useSession()
  const { send } = useAction()
  const navigate = useNavigate()
  const [dialog, setDialog] = useState<'edit' | 'adjust' | 'image' | 'delete' | null>(null)
  const { data: product, error } = useRecord<Product>(`/products/${id}`)
  const defaults = useMemo(() => productDefaults(product ?? null), [product])
  if (error) return <ErrorState error={error} />
  if (!product) return <PageSkeleton />
  const close = (open: boolean) => !open && setDialog(null)
  const manage = can('inventory.manage')

  return (
    <>
      <PageHeader
        title={product.name}
        badge={<StatusBadge status={product.is_active ? 'active' : 'inactive'} />}
        description={product.sku}
        actions={
          manage && (
            <>
              <Button variant="danger" onClick={() => setDialog('delete')}>
                Delete
              </Button>
              <Button variant="outline" onClick={() => setDialog('adjust')}>
                <SlidersHorizontal aria-hidden /> Adjust stock
              </Button>
              <Button onClick={() => setDialog('edit')}>Edit product</Button>
            </>
          )
        }
      />
      <div className="grid gap-5 lg:grid-cols-3">
        <Panel title="Details" className="lg:col-span-2">
          <Details
            columns={3}
            items={[
              ['Selling price', money(product.selling_price, currency)],
              ['Purchase price', money(product.purchase_price, currency)],
              ['Average cost', money(product.average_cost, currency)],
              ['Category', product.category?.name],
              ['Tax', product.tax_rate?.name],
              ['Reorder level', `${quantity(product.reorder_level)} ${product.unit}`],
              ['Description', product.description],
            ]}
          />
        </Panel>
        <Panel
          title="Image"
          actions={
            manage && (
              <Button variant="link" size="link" onClick={() => setDialog('image')}>
                {product.has_image ? 'Replace' : 'Add'}
              </Button>
            )
          }
        >
          <ProductImage product={product} />
        </Panel>
        <Panel title="Stock by warehouse" flush className="lg:col-span-3">
          {product.stock_levels?.length === 0 ? (
            <EmptyState title="No stock recorded yet">Adjust stock to enter the opening balance.</EmptyState>
          ) : (
            <table className="w-full text-left">
              <thead>
                <tr className="border-b text-[13px] text-muted-foreground">
                  <th className="px-4 py-2.5 font-medium">Warehouse</th>
                  <th className="px-4 py-2.5 text-right font-medium">On hand</th>
                  <th className="px-4 py-2.5 text-right font-medium">Reserved for orders</th>
                </tr>
              </thead>
              <tbody className="tabular-nums">
                {product.stock_levels?.map((level) => (
                  <tr key={level.warehouse_id} className="border-b last:border-0">
                    <td className="px-4 py-2.5">{level.warehouse}</td>
                    <td className="px-4 py-2.5 text-right">{quantity(level.on_hand)}</td>
                    <td className="px-4 py-2.5 text-right">{quantity(level.reserved)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </Panel>
        <div className="lg:col-span-3">
          <h2 className="mb-2 font-semibold">Stock history</h2>
          <MovementTable productId={product.id} />
        </div>
      </div>

      <FormDialog
        key={`e${dialog}`}
        open={dialog === 'edit'}
        onOpenChange={close}
        title="Edit product"
        schema={productSchema}
        defaults={defaults}
        fields={productFields(product)}
        submitLabel="Save changes"
        onSubmit={(values) => send('put', `/products/${id}`, values, 'Changes saved')}
      />
      <AdjustDialog key={`a${dialog}`} open={dialog === 'adjust'} onOpenChange={close} product={product} />
      <FormDialog
        key={`i${dialog}`}
        open={dialog === 'image'}
        onOpenChange={close}
        title="Product image"
        schema={imageSchema}
        defaults={{ image: undefined }}
        fields={[
          {
            name: 'image',
            label: 'Image',
            type: 'file',
            accept: '.jpg,.jpeg,.png,.webp',
            hint: 'JPG, PNG or WebP, up to 2 MB.',
            wide: true,
          },
        ]}
        submitLabel="Save image"
        onSubmit={(values) => {
          const body = new FormData()
          body.append('image', values.image)
          return send('post', `/products/${id}/image`, body, 'Image saved')
        }}
      />
      <Confirm
        open={dialog === 'delete'}
        onOpenChange={close}
        title={`Delete ${product.name}?`}
        confirmLabel="Delete product"
        danger
        onConfirm={async () => {
          await api.delete(`/products/${id}`)
          await navigate('/inventory/products')
        }}
      >
        Old orders and invoices keep showing it. Its SKU cannot be used again.
      </Confirm>
    </>
  )
}
