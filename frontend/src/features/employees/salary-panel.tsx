import { zodResolver } from '@hookform/resolvers/zod'
import { Plus, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { Controller, useFieldArray, useForm } from 'react-hook-form'
import * as z from 'zod'
import { EntitySelect } from '@/components/shared/entity-select'
import { Panel } from '@/components/shared/page'
import { EmptyState, ErrorState, PageSkeleton } from '@/components/shared/states'
import { Button } from '@/components/ui/button'
import { Dialog } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { useAction } from '@/hooks/use-action'
import { useRecord } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import { toApiError } from '@/lib/api'
import type { SalaryStructure } from '@/types'
import { date, money } from '@/utils/format'
import { amount, id, isoDate, positiveAmount } from '@/utils/schema'

const schema = z.object({
  basic_salary: positiveAmount,
  effective_from: isoDate,
  items: z.array(z.object({ salary_component_id: id, value: amount, name: z.string().optional() })),
})

export function SalaryPanel({ employeeId }: { employeeId: number }) {
  const { currency } = useSession()
  const [open, setOpen] = useState(false)
  const { data, error } = useRecord<SalaryStructure[]>(`/employees/${employeeId}/salary`)
  if (error) return <ErrorState error={error} />
  if (!data) return <PageSkeleton />

  return (
    <Panel
      title="Salary history"
      flush
      actions={
        <Button size="sm" variant="outline" onClick={() => setOpen(true)}>
          {data.length ? 'Change salary' : 'Set salary'}
        </Button>
      }
    >
      {data.length === 0 ? (
        <EmptyState title="No salary set up">Payroll skips employees without a salary.</EmptyState>
      ) : (
        data.map((row) => (
          <div key={row.id} className="border-b px-4 py-3 last:border-0">
            <div className="flex justify-between font-medium">
              <span>From {date(row.effective_from)}</span>
              <span className="tabular-nums">{money(row.basic_salary, currency)}</span>
            </div>
            {row.items.map((item) => (
              <div key={item.id} className="flex justify-between text-muted-foreground">
                <span>
                  {item.name} ({item.type})
                </span>
                <span className="tabular-nums">
                  {item.calculation === 'fixed' ? money(item.value, currency) : `${item.value}% of basic`}
                </span>
              </div>
            ))}
          </div>
        ))
      )}
      <Dialog
        open={open}
        onOpenChange={setOpen}
        title="Set salary"
        description="Payrolls that end on or after the start date use it. Earlier salaries are kept."
      >
        <SalaryForm employeeId={employeeId} current={data[0]} onDone={() => setOpen(false)} />
      </Dialog>
    </Panel>
  )
}

function SalaryForm({
  employeeId,
  current,
  onDone,
}: {
  employeeId: number
  current?: SalaryStructure
  onDone: () => void
}) {
  const { today } = useSession()
  const { send } = useAction()
  const form = useForm({
    resolver: zodResolver(schema),
    defaultValues: {
      basic_salary: current?.basic_salary ?? '',
      effective_from: today,
      items:
        current?.items.map((i) => ({
          salary_component_id: i.salary_component_id,
          value: i.value,
          name: i.name,
        })) ?? [],
    },
  })
  const { fields, append, remove } = useFieldArray({ control: form.control, name: 'items' })
  const { errors, isSubmitting } = form.formState

  const submit = form.handleSubmit(async (values) => {
    try {
      await send('post', `/employees/${employeeId}/salary`, values, 'Salary saved')
      onDone()
    } catch (e) {
      form.setError('root', { message: toApiError(e).message })
    }
  })

  return (
    <form onSubmit={submit} noValidate className="space-y-4">
      <div className="grid gap-4 sm:grid-cols-2">
        <label className="space-y-1.5 font-medium">
          Basic monthly salary
          <Input
            inputMode="decimal"
            aria-invalid={!!errors.basic_salary || undefined}
            {...form.register('basic_salary')}
          />
          {errors.basic_salary && (
            <span className="block text-[13px] font-normal text-danger">{errors.basic_salary.message}</span>
          )}
        </label>
        <label className="space-y-1.5 font-medium">
          Starts on
          <Input type="date" {...form.register('effective_from')} />
        </label>
      </div>
      <fieldset className="space-y-2">
        <legend className="mb-1.5 font-medium">Allowances and deductions</legend>
        {fields.map((field, index) => (
          <div key={field.id} className="flex items-start gap-2">
            <div className="flex-1">
              <Controller
                control={form.control}
                name={`items.${index}.salary_component_id`}
                render={({ field: control, fieldState }) => (
                  <EntitySelect
                    aria-label="Component"
                    url="/salary-components"
                    value={control.value || null}
                    valueLabel={field.name}
                    onChange={(v) => control.onChange(v ?? 0)}
                    invalid={!!fieldState.error}
                  />
                )}
              />
            </div>
            <Input
              className="w-32 text-right"
              inputMode="decimal"
              aria-label="Amount or percent"
              aria-invalid={!!errors.items?.[index]?.value || undefined}
              {...form.register(`items.${index}.value`)}
            />
            <Button variant="ghost" size="icon" aria-label="Remove line" onClick={() => remove(index)}>
              <Trash2 />
            </Button>
          </div>
        ))}
        <Button variant="outline" size="sm" onClick={() => append({ salary_component_id: 0, value: '' })}>
          <Plus aria-hidden /> Add line
        </Button>
        <p className="text-[13px] text-muted-foreground">
          Enter an amount, or a percentage for components based on basic salary. Manage components under
          Payroll.
        </p>
      </fieldset>
      {errors.root && (
        <p role="alert" className="rounded-md bg-danger-soft px-3 py-2 text-danger">
          {errors.root.message}
        </p>
      )}
      <div className="flex justify-end">
        <Button type="submit" loading={isSubmitting}>
          Save salary
        </Button>
      </div>
    </form>
  )
}
