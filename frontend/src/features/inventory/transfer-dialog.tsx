import { zodResolver } from '@hookform/resolvers/zod'
import { Controller, useForm } from 'react-hook-form'
import * as z from 'zod'
import { FormRow, saveError } from '@/components/shared/document-form'
import { EntitySelect } from '@/components/shared/entity-select'
import { LineEditor } from '@/components/shared/line-editor'
import { Button } from '@/components/ui/button'
import { Dialog } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { useAction } from '@/hooks/use-action'
import { id, optionalText, qty } from '@/utils/schema'

const schema = z
  .object({
    from_warehouse_id: id,
    to_warehouse_id: id,
    note: optionalText(500),
    items: z.array(z.object({ product_id: id, quantity: qty })).min(1),
  })
  .refine((v) => v.from_warehouse_id !== v.to_warehouse_id, {
    path: ['to_warehouse_id'],
    message: 'Choose a different warehouse',
  })

export function TransferDialog({
  open,
  onOpenChange,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
}) {
  return (
    <Dialog
      open={open}
      onOpenChange={onOpenChange}
      title="Transfer stock"
      description="Moves stock between warehouses straight away."
      wide
    >
      <TransferForm onDone={() => onOpenChange(false)} />
    </Dialog>
  )
}

function TransferForm({ onDone }: { onDone: () => void }) {
  const { send } = useAction()
  const form = useForm<z.input<typeof schema>, unknown, z.output<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: {
      from_warehouse_id: undefined,
      to_warehouse_id: undefined,
      note: '',
      items: [{ product_id: undefined, quantity: '' }],
    },
  })
  const { errors, isSubmitting } = form.formState
  const submit = form.handleSubmit(async (values) => {
    try {
      await send('post', '/stock/transfers', values, 'Stock transferred')
      onDone()
    } catch (e) {
      form.setError('root', { message: saveError(e) })
    }
  })

  return (
    <form onSubmit={submit} noValidate className="space-y-4">
      <div className="grid gap-4 sm:grid-cols-3">
        {(['from_warehouse_id', 'to_warehouse_id'] as const).map((name) => (
          <FormRow
            key={name}
            label={name === 'from_warehouse_id' ? 'From' : 'To'}
            htmlFor={name}
            error={errors[name]?.message}
          >
            <Controller
              control={form.control}
              name={name}
              render={({ field }) => (
                <EntitySelect
                  id={name}
                  url="/warehouses"
                  value={field.value}
                  onChange={field.onChange}
                  invalid={!!errors[name]}
                />
              )}
            />
          </FormRow>
        ))}
        <FormRow label="Note" optional htmlFor="transfer-note">
          <Input id="transfer-note" {...form.register('note')} />
        </FormRow>
      </div>
      <LineEditor
        control={form.control as never}
        register={form.register as never}
        errors={errors as never}
        show={{}}
        blank={{ product_id: null, quantity: '' }}
      />
      {errors.root && (
        <p role="alert" className="rounded-md bg-danger-soft px-3 py-2 text-danger">
          {errors.root.message}
        </p>
      )}
      <div className="flex justify-end">
        <Button type="submit" loading={isSubmitting}>
          Transfer stock
        </Button>
      </div>
    </form>
  )
}
