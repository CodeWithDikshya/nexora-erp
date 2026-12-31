import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery } from '@tanstack/react-query'
import { useEffect, useState } from 'react'
import { Controller, useForm, useWatch } from 'react-hook-form'
import { useNavigate, useParams } from 'react-router'
import * as z from 'zod'
import { TotalsList } from '@/components/shared/document'
import { FormFooter, FormRow, saveError } from '@/components/shared/document-form'
import { EntitySelect } from '@/components/shared/entity-select'
import { type Line, LineEditor } from '@/components/shared/line-editor'
import { PageHeader, Panel } from '@/components/shared/page'
import { ErrorState, PageSkeleton } from '@/components/shared/states'
import { Input } from '@/components/ui/input'
import { useAction } from '@/hooks/use-action'
import { useList, useRecord } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import { api } from '@/lib/api'
import type { Invoice, Named } from '@/types'
import { money } from '@/utils/format'
import {
  amount,
  id as idSchema,
  optionalDate,
  optionalId,
  optionalText,
  percent,
  qty,
  text,
} from '@/utils/schema'

const lineSchema = z.object({
  product_id: optionalId,
  description: text(),
  quantity: qty,
  unit_price: amount,
  discount_percent: percent,
  tax_rate_id: optionalId,
})
const schema = z.object({
  customer_id: idSchema,
  due_date: optionalDate,
  notes: optionalText(1000),
  items: z.array(lineSchema).min(1),
})
type FormInput = z.input<typeof schema>
const blank = {
  product_id: null,
  description: '',
  quantity: '1',
  unit_price: '',
  discount_percent: '0',
  tax_rate_id: null,
}

export function InvoiceFormPage() {
  const { id } = useParams()
  const { data: invoice, error } = useRecord<Invoice>(`/invoices/${id}`, Boolean(id))
  const rates = useList<Named & { rate: string }>('/tax-rates', { per_page: '100' })
  if (error) return <ErrorState error={error} />
  if ((id && !invoice) || !rates.data) return <PageSkeleton />

  // The invoice stores the percentage it was priced with, so match it back to a rate for editing.
  const rateFor = (value: string) =>
    value === '0.000' ? undefined : rates.data.data.find((rate) => rate.rate === value)
  return (
    <>
      <PageHeader
        title={invoice ? 'Edit draft invoice' : 'New invoice'}
        description="It gets its number when you issue it."
      />
      <InvoiceForm
        id={id}
        customerName={invoice?.customer?.name}
        defaults={{
          customer_id: invoice?.customer_id as number,
          due_date: invoice?.due_date ?? '',
          notes: invoice?.notes ?? '',
          items: invoice?.items?.map((i) => ({
            product_id: i.product_id,
            description: i.description,
            quantity: i.quantity,
            unit_price: i.unit_price,
            discount_percent: i.discount_percent,
            tax_rate_id: rateFor(i.tax_percent)?.id ?? null,
            product_name: i.product_id ? i.description : undefined,
            tax_name: rateFor(i.tax_percent)?.name,
          })) ?? [blank],
        }}
      />
    </>
  )
}

function InvoiceForm({
  id,
  customerName,
  defaults,
}: {
  id?: string
  customerName?: string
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
      const { data } = await send<{ data: Invoice }>(
        id ? 'put' : 'post',
        id ? `/invoices/${id}` : '/invoices',
        values,
        id ? 'Invoice saved' : 'Draft invoice created',
      )
      await navigate(`/invoices/${data.id}`, { replace: true })
    } catch (e) {
      form.setError('root', { message: saveError(e) })
    }
  })
  const items = useWatch({ control: form.control, name: 'items' })

  return (
    <form onSubmit={submit} noValidate className="space-y-5">
      <Panel>
        <div className="grid gap-4 sm:grid-cols-3">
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
                  valueLabel={customerName}
                  onChange={field.onChange}
                  invalid={!!errors.customer_id}
                />
              )}
            />
          </FormRow>
          <FormRow label="Due date" optional htmlFor="due_date" error={errors.due_date?.message}>
            <Input id="due_date" type="date" {...form.register('due_date')} />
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
        show={{ description: true, price: true, discount: true, tax: true }}
        blank={blank as Line}
        onProduct={(index, product) => {
          form.setValue(`items.${index}.description`, product.name, { shouldValidate: true })
          form.setValue(`items.${index}.unit_price`, product.selling_price, { shouldValidate: true })
          form.setValue(`items.${index}.tax_rate_id`, product.tax_rate_id)
        }}
      />
      <Preview items={items} />
      <FormFooter
        error={errors.root?.message}
        busy={isSubmitting}
        submitLabel={id ? 'Save invoice' : 'Create draft invoice'}
      />
    </form>
  )
}

interface Totals {
  subtotal: string
  discount_total: string
  tax_total: string
  total: string
}

/** Totals come from the server while typing, so the form can never disagree with the saved invoice. */
function Preview({ items }: { items: FormInput['items'] }) {
  const { currency } = useSession()
  const parsed = z.array(lineSchema.extend({ description: z.string() })).safeParse(items)
  const key = parsed.success
    ? JSON.stringify(parsed.data.map((item) => ({ ...item, description: null })))
    : null
  const [settled, setSettled] = useState(key)
  useEffect(() => {
    const timer = setTimeout(() => setSettled(key), 300)
    return () => clearTimeout(timer)
  }, [key])
  const { data } = useQuery({
    queryKey: ['invoice-preview', settled],
    queryFn: async ({ signal }) =>
      (await api.post<{ data: Totals }>('/invoices/preview', { items: JSON.parse(settled!) }, { signal }))
        .data.data,
    enabled: settled !== null,
    staleTime: Infinity,
  })

  return (
    <div className="rounded-lg border bg-surface" aria-live="polite">
      {settled && data ? (
        <TotalsList
          rows={[
            ['Subtotal', money(data.subtotal)],
            ['Discount', data.discount_total === '0.00' ? money('0') : `−${money(data.discount_total)}`],
            ['Tax', money(data.tax_total)],
          ]}
          total={money(data.total, currency)}
        />
      ) : (
        <p className="px-4 py-3 text-right text-muted-foreground">
          Totals appear once every line has a quantity and price.
        </p>
      )}
    </div>
  )
}
