import { zodResolver } from '@hookform/resolvers/zod'
import { Controller, useForm } from 'react-hook-form'
import { useNavigate, useParams } from 'react-router'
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
import type { SalesOrder } from '@/types'
import { id as idSchema, isoDate, optionalText, percent, qty } from '@/utils/schema'

const schema = z.object({
  customer_id: idSchema,
  warehouse_id: idSchema,
  order_date: isoDate,
  notes: optionalText(1000),
  items: z.array(z.object({ product_id: idSchema, quantity: qty, discount_percent: percent })).min(1),
})
type FormInput = z.input<typeof schema>

export function SalesOrderFormPage() {
  const { id } = useParams()
  const { today } = useSession()
  const { data: order, error } = useRecord<SalesOrder>(`/sales-orders/${id}`, Boolean(id))
  if (error) return <ErrorState error={error} />
  if (id && !order) return <PageSkeleton />
  return (
    <>
      <PageHeader
        title={order ? `Edit ${order.number}` : 'New sales order'}
        description="Prices and tax come from each product. Stock is reserved when you confirm the order."
      />
      <OrderForm
        id={id}
        names={{ customer: order?.customer?.name, warehouse: order?.warehouse?.name }}
        defaults={{
          customer_id: order?.customer_id as number,
          warehouse_id: order?.warehouse_id as number,
          order_date: order?.order_date ?? today,
          notes: order?.notes ?? '',
          items: order?.items?.map((i) => ({
            product_id: i.product_id!,
            quantity: i.quantity,
            discount_percent: i.discount_percent,
            product_name: i.description,
          })) ?? [{ product_id: undefined as unknown as number, quantity: '', discount_percent: '0' }],
        }}
      />
    </>
  )
}

function OrderForm({
  id,
  names,
  defaults,
}: {
  id?: string
  names: { customer?: string; warehouse?: string }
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
      const { data } = await send<{ data: SalesOrder }>(
        id ? 'put' : 'post',
        id ? `/sales-orders/${id}` : '/sales-orders',
        values,
        id ? 'Order saved' : 'Draft order created',
      )
      await navigate(`/sales-orders/${data.id}`, { replace: true })
    } catch (e) {
      form.setError('root', { message: saveError(e) })
    }
  })

  return (
    <form onSubmit={submit} noValidate className="space-y-5">
      <Panel>
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <FormRow label="Customer" htmlFor="customer" error={errors.customer_id?.message}>
            <Controller
              control={form.control}
              name="customer_id"
              render={({ field }) => (
                <EntitySelect
                  id="customer"
                  url="/customers"
                  params={{ is_active: '1' }}
                  value={field.value}
                  valueLabel={names.customer}
                  onChange={field.onChange}
                  invalid={!!errors.customer_id}
                />
              )}
            />
          </FormRow>
          <FormRow label="From warehouse" htmlFor="warehouse" error={errors.warehouse_id?.message}>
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
          <FormRow label="Notes" optional htmlFor="notes">
            <Input id="notes" {...form.register('notes')} />
          </FormRow>
        </div>
      </Panel>
      <LineEditor
        control={form.control as never}
        register={form.register as never}
        errors={errors as never}
        show={{ discount: true }}
        blank={{ product_id: null, quantity: '', discount_percent: '0' }}
      />
      <FormFooter
        error={errors.root?.message}
        busy={isSubmitting}
        submitLabel={id ? 'Save order' : 'Create draft order'}
      />
    </form>
  )
}
