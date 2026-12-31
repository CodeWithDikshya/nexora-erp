import { zodResolver } from '@hookform/resolvers/zod'
import { Controller, useForm } from 'react-hook-form'
import { useNavigate, useParams, useSearchParams } from 'react-router'
import * as z from 'zod'
import { FormFooter, FormRow, saveError } from '@/components/shared/document-form'
import { EntitySelect } from '@/components/shared/entity-select'
import { LineEditor } from '@/components/shared/line-editor'
import { PageHeader, Panel } from '@/components/shared/page'
import { ErrorState, PageSkeleton } from '@/components/shared/states'
import { Input } from '@/components/ui/input'
import { useAction } from '@/hooks/use-action'
import { useRecord } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import type { PurchaseOrder } from '@/types'
import { amount, id as idSchema, isoDate, optionalDate, optionalText, percent, qty } from '@/utils/schema'
import type { Requisition } from './requisitions'

const schema = z
  .object({
    supplier_id: idSchema,
    warehouse_id: idSchema,
    order_date: isoDate,
    expected_date: optionalDate,
    notes: optionalText(1000),
    items: z
      .array(z.object({ product_id: idSchema, quantity: qty, unit_price: amount, discount_percent: percent }))
      .min(1),
  })
  .refine((v) => !v.expected_date || v.expected_date >= v.order_date, {
    path: ['expected_date'],
    message: 'Must be on or after the order date',
  })
type FormInput = z.input<typeof schema>

export function PurchaseOrderFormPage() {
  const { id } = useParams()
  const [params] = useSearchParams()
  const requisitionId = params.get('requisition')
  const order = useRecord<PurchaseOrder>(`/purchase-orders/${id}`, Boolean(id))
  const requisition = useRecord<Requisition>(
    `/purchase-requisitions/${requisitionId}`,
    Boolean(requisitionId),
  )
  const { today } = useSession()
  const error = order.error ?? requisition.error
  if (error) return <ErrorState error={error} />
  if ((id && !order.data) || (requisitionId && !requisition.data)) return <PageSkeleton />

  const existing = order.data
  const lines = existing
    ? existing.items!.map((i) => ({
        product_id: i.product_id!,
        quantity: i.quantity,
        unit_price: i.unit_price,
        discount_percent: i.discount_percent,
        product_name: i.description,
      }))
    : requisition.data
      ? requisition.data.items.map((i) => ({
          product_id: i.product_id,
          quantity: i.quantity,
          unit_price: i.product.purchase_price,
          discount_percent: '0',
          product_name: i.product.name,
        }))
      : [{ product_id: undefined as unknown as number, quantity: '', unit_price: '', discount_percent: '0' }]

  return (
    <>
      <PageHeader
        title={existing ? `Edit ${existing.number}` : 'New purchase order'}
        description={requisition.data && `From requisition ${requisition.data.number}`}
      />
      <OrderForm
        id={id}
        requisitionId={requisitionId}
        names={{ supplier: existing?.supplier?.name, warehouse: existing?.warehouse?.name }}
        defaults={{
          supplier_id: existing?.supplier_id as number,
          warehouse_id: existing?.warehouse_id as number,
          order_date: existing?.order_date ?? today,
          expected_date: existing?.expected_date ?? '',
          notes: existing?.notes ?? '',
          items: lines,
        }}
      />
    </>
  )
}

function OrderForm({
  id,
  requisitionId,
  names,
  defaults,
}: {
  id?: string
  requisitionId: string | null
  names: { supplier?: string; warehouse?: string }
  defaults: FormInput
}) {
  const { send } = useAction()
  const navigate = useNavigate()
  const form = useForm<FormInput, unknown, z.output<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: defaults,
  })
  const { errors, isSubmitting } = form.formState

  const submit = form.handleSubmit(async (values) => {
    try {
      const body = { ...values, purchase_requisition_id: requisitionId ? Number(requisitionId) : null }
      const { data } = await send<{ data: PurchaseOrder }>(
        id ? 'put' : 'post',
        id ? `/purchase-orders/${id}` : '/purchase-orders',
        body,
        id ? 'Order saved' : 'Draft order created',
      )
      await navigate(`/purchase-orders/${data.id}`, { replace: true })
    } catch (e) {
      form.setError('root', { message: saveError(e) })
    }
  })

  return (
    <form onSubmit={submit} noValidate className="space-y-5">
      <Panel>
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <FormRow label="Supplier" htmlFor="supplier" error={errors.supplier_id?.message}>
            <Controller
              control={form.control}
              name="supplier_id"
              render={({ field }) => (
                <EntitySelect
                  id="supplier"
                  url="/suppliers"
                  params={{ is_active: '1' }}
                  value={field.value}
                  valueLabel={names.supplier}
                  onChange={field.onChange}
                  invalid={!!errors.supplier_id}
                />
              )}
            />
          </FormRow>
          <FormRow label="Deliver to" htmlFor="warehouse" error={errors.warehouse_id?.message}>
            <Controller
              control={form.control}
              name="warehouse_id"
              render={({ field }) => (
                <EntitySelect
                  id="warehouse"
                  url="/warehouses"
                  params={{ is_active: '1' }}
                  value={field.value}
                  valueLabel={names.warehouse}
                  onChange={field.onChange}
                  invalid={!!errors.warehouse_id}
                />
              )}
            />
          </FormRow>
          <FormRow label="Order date" htmlFor="order_date" error={errors.order_date?.message}>
            <Input id="order_date" type="date" {...form.register('order_date')} />
          </FormRow>
          <FormRow label="Expected" optional htmlFor="expected_date" error={errors.expected_date?.message}>
            <Input id="expected_date" type="date" {...form.register('expected_date')} />
          </FormRow>
        </div>
      </Panel>
      <LineEditor
        control={form.control as never}
        register={form.register as never}
        errors={errors as never}
        show={{ price: true, discount: true }}
        blank={{ product_id: null, quantity: '', unit_price: '', discount_percent: '0' }}
        onProduct={(index, product) =>
          form.setValue(`items.${index}.unit_price`, product.purchase_price, { shouldValidate: true })
        }
      />
      <Panel>
        <FormRow label="Notes" optional htmlFor="notes">
          <Input id="notes" {...form.register('notes')} />
        </FormRow>
      </Panel>
      <FormFooter
        error={errors.root?.message}
        busy={isSubmitting}
        submitLabel={id ? 'Save order' : 'Create draft order'}
      />
    </form>
  )
}
