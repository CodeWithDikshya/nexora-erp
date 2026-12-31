import { zodResolver } from '@hookform/resolvers/zod'
import { Plus } from 'lucide-react'
import { useMemo, useState } from 'react'
import { useForm } from 'react-hook-form'
import { useNavigate } from 'react-router'
import * as z from 'zod'
import { type Column, DataTable } from '@/components/shared/data-table'
import { FormRow, saveError } from '@/components/shared/document-form'
import { LineEditor } from '@/components/shared/line-editor'
import { PageHeader } from '@/components/shared/page'
import { StatusBadge } from '@/components/shared/status-badge'
import { Button } from '@/components/ui/button'
import { Dialog } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { useAction } from '@/hooks/use-action'
import { useSession } from '@/hooks/use-session'
import { dateTime, label, quantity } from '@/utils/format'
import { id, optionalText, qty } from '@/utils/schema'

export interface Requisition {
  id: number
  number: string
  status: string
  note: string | null
  created_at: string
  created_by: string | null
  items: {
    id: number
    product_id: number
    quantity: string
    product: { name: string; unit: string; purchase_price: string }
  }[]
}

const statuses = ['pending', 'approved', 'rejected', 'ordered'].map((value) => ({
  value,
  label: label(value),
}))

export function RequisitionsPage() {
  const { can, timezone } = useSession()
  const { quick } = useAction()
  const navigate = useNavigate()
  const [open, setOpen] = useState(false)
  const approve = can('purchases.approve')
  const create = can('purchases.create')

  const columns = useMemo<Column<Requisition>[]>(
    () => [
      { key: 'number', header: 'Requisition', cell: (r) => <span className="font-medium">{r.number}</span> },
      {
        key: 'items',
        header: 'Items',
        cell: (r) => r.items.map((i) => `${quantity(i.quantity)} × ${i.product.name}`).join(', '),
      },
      { key: 'note', header: 'Reason', secondary: true, cell: (r) => r.note },
      {
        key: 'created_at',
        header: 'Requested',
        sortable: true,
        secondary: true,
        cell: (r) => `${dateTime(r.created_at, timezone)}, ${r.created_by}`,
      },
      { key: 'status', header: 'Status', cell: (r) => <StatusBadge status={r.status} /> },
      {
        key: 'actions',
        header: '',
        align: 'right',
        cell: (r) => (
          <span className="inline-flex gap-3">
            {r.status === 'pending' && approve && (
              <>
                <Button
                  variant="link"
                  size="link"
                  onClick={() =>
                    void quick(
                      'post',
                      `/purchase-requisitions/${r.id}/review`,
                      { approve: true },
                      'Requisition approved',
                    )
                  }
                >
                  Approve
                </Button>
                <Button
                  variant="link"
                  size="link"
                  className="text-danger"
                  onClick={() =>
                    void quick(
                      'post',
                      `/purchase-requisitions/${r.id}/review`,
                      { approve: false },
                      'Requisition rejected',
                    )
                  }
                >
                  Reject
                </Button>
              </>
            )}
            {r.status === 'approved' && create && (
              <Button
                variant="link"
                size="link"
                onClick={() => void navigate(`/purchase-orders/new?requisition=${r.id}`)}
              >
                Create order
              </Button>
            )}
          </span>
        ),
      },
    ],
    [approve, create, navigate, quick, timezone],
  )

  return (
    <>
      <PageHeader
        title="Requisitions"
        description="Ask for goods first. Once approved, a requisition becomes a purchase order."
        actions={
          create && (
            <Button onClick={() => setOpen(true)}>
              <Plus aria-hidden /> New requisition
            </Button>
          )
        }
      />
      <DataTable
        url="/purchase-requisitions"
        columns={columns}
        searchLabel="Search number or reason"
        filters={[{ key: 'status', label: 'Status', options: statuses }]}
        empty={{ title: 'No requisitions yet' }}
      />
      <Dialog open={open} onOpenChange={setOpen} title="New requisition" wide>
        <RequisitionForm onDone={() => setOpen(false)} />
      </Dialog>
    </>
  )
}

const schema = z.object({
  note: optionalText(500),
  items: z.array(z.object({ product_id: id, quantity: qty })).min(1),
})

function RequisitionForm({ onDone }: { onDone: () => void }) {
  const { send } = useAction()
  const form = useForm<z.input<typeof schema>, unknown, z.output<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: { note: '', items: [{ product_id: undefined, quantity: '' }] },
  })
  const { errors, isSubmitting } = form.formState
  const submit = form.handleSubmit(async (values) => {
    try {
      await send('post', '/purchase-requisitions', values, 'Requisition sent')
      onDone()
    } catch (e) {
      form.setError('root', { message: saveError(e) })
    }
  })
  return (
    <form onSubmit={submit} noValidate className="space-y-4">
      <LineEditor
        control={form.control as never}
        register={form.register as never}
        errors={errors as never}
        show={{}}
        blank={{ product_id: null, quantity: '' }}
      />
      <FormRow label="Reason" optional htmlFor="requisition-note">
        <Input id="requisition-note" {...form.register('note')} />
      </FormRow>
      {errors.root && (
        <p role="alert" className="rounded-md bg-danger-soft px-3 py-2 text-danger">
          {errors.root.message}
        </p>
      )}
      <div className="flex justify-end">
        <Button type="submit" loading={isSubmitting}>
          Send requisition
        </Button>
      </div>
    </form>
  )
}
