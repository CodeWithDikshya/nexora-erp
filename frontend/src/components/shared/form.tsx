import { zodResolver } from '@hookform/resolvers/zod'
import { type ReactNode, useId } from 'react'
import {
  Controller,
  type DefaultValues,
  type FieldValues,
  type Path,
  type Resolver,
  useForm,
} from 'react-hook-form'
import type * as z from 'zod'
import { Button } from '@/components/ui/button'
import { Dialog } from '@/components/ui/dialog'
import { Checkbox, Input, Select, Textarea } from '@/components/ui/input'
import { toApiError } from '@/lib/api'
import { cn } from '@/lib/utils'
import { EntitySelect } from './entity-select'

interface FieldBase {
  name: string
  label: string
  hint?: string
  optional?: boolean
  wide?: boolean
}

export type Field = FieldBase &
  (
    | {
        type?:
          'text' | 'email' | 'password' | 'date' | 'time' | 'textarea' | 'decimal' | 'number' | 'checkbox'
      }
    | { type: 'file'; accept: string }
    | { type: 'select'; options: { value: string; label: string }[] }
    | { type: 'entity'; url: string; params?: Record<string, string>; valueLabel?: string }
    | {
        type: 'custom'
        render: (value: unknown, onChange: (value: unknown) => void, error?: string) => ReactNode
      }
  )

interface FormProps<S extends z.ZodType<FieldValues, FieldValues>> {
  schema: S
  fields: Field[]
  defaults: DefaultValues<z.input<S>>
  submitLabel: string
  onSubmit: (values: z.output<S>) => Promise<unknown>
  onCancel?: () => void
  children?: ReactNode
}

/** A labelled, validated form. Messages from the server land on the field they are about. */
export function SchemaForm<S extends z.ZodType<FieldValues, FieldValues>>({
  schema,
  fields,
  defaults,
  submitLabel,
  onSubmit,
  onCancel,
  children,
}: FormProps<S>) {
  const prefix = useId()
  const form = useForm<z.input<S>, unknown, z.output<S>>({
    resolver: zodResolver(schema) as unknown as Resolver<z.input<S>, unknown, z.output<S>>,
    defaultValues: defaults,
  })
  const { errors, isSubmitting } = form.formState

  const submit = form.handleSubmit(async (values) => {
    try {
      await onSubmit(values)
    } catch (error) {
      const { message, fields: messages } = toApiError(error)
      const known = new Set(fields.map((f) => f.name))
      let placed = false
      for (const [key, text] of Object.entries(messages)) {
        const name = key.split('.')[0]!
        if (known.has(name)) {
          form.setError(name as Path<z.input<S>>, { message: text })
          placed = true
        }
      }
      if (!placed) form.setError('root', { message })
    }
  })

  return (
    <form onSubmit={submit} noValidate className="space-y-4">
      <div className="grid gap-4 sm:grid-cols-2">
        {fields.map((field) => {
          const id = `${prefix}-${field.name}`
          const name = field.name as Path<z.input<S>>
          const error = errors[field.name]?.message as string | undefined
          const describedBy =
            [field.hint && `${id}-hint`, error && `${id}-error`].filter(Boolean).join(' ') || undefined
          const shared = { id, 'aria-invalid': error ? true : undefined, 'aria-describedby': describedBy }
          const wide = field.wide || field.type === 'textarea' || field.type === 'custom'
          const notes = (
            <>
              {field.hint && (
                <p id={`${id}-hint`} className="text-[13px] text-muted-foreground">
                  {field.hint}
                </p>
              )}
              {error && (
                <p id={`${id}-error`} role="alert" className="text-[13px] text-danger">
                  {error}
                </p>
              )}
            </>
          )

          if (field.type === 'checkbox') {
            return (
              <div key={field.name} className={cn('space-y-1 self-end pb-1.5', wide && 'sm:col-span-2')}>
                <label className="flex items-center gap-2.5" htmlFor={id}>
                  <Checkbox {...shared} {...form.register(name)} />
                  {field.label}
                </label>
                {notes}
              </div>
            )
          }

          return (
            <div key={field.name} className={cn('space-y-1.5', wide && 'sm:col-span-2')}>
              <label htmlFor={id} className="block font-medium">
                {field.label}
                {field.optional && <span className="font-normal text-muted-foreground"> (optional)</span>}
              </label>
              {field.type === 'textarea' ? (
                <Textarea {...shared} {...form.register(name)} />
              ) : field.type === 'select' ? (
                <Select {...shared} {...form.register(name)}>
                  {field.options.map((option) => (
                    <option key={option.value} value={option.value}>
                      {option.label}
                    </option>
                  ))}
                </Select>
              ) : field.type === 'entity' ? (
                <Controller
                  control={form.control}
                  name={name}
                  render={({ field: control }) => (
                    <EntitySelect
                      id={id}
                      url={field.url}
                      params={field.params}
                      value={control.value as number | null}
                      valueLabel={field.valueLabel}
                      onChange={(v) => control.onChange(v)}
                      clearable={field.optional}
                      invalid={Boolean(error)}
                    />
                  )}
                />
              ) : field.type === 'file' ? (
                <Controller
                  control={form.control}
                  name={name}
                  render={({ field: control }) => (
                    <Input
                      {...shared}
                      type="file"
                      accept={field.accept}
                      onChange={(e) => control.onChange(e.target.files?.[0] ?? null)}
                    />
                  )}
                />
              ) : field.type === 'custom' ? (
                <Controller
                  control={form.control}
                  name={name}
                  render={({ field: control }) => <>{field.render(control.value, control.onChange, error)}</>}
                />
              ) : (
                <Input
                  {...shared}
                  {...form.register(name)}
                  type={field.type === 'decimal' ? 'text' : (field.type ?? 'text')}
                  inputMode={field.type === 'decimal' ? 'decimal' : undefined}
                  autoComplete={field.type === 'password' ? 'new-password' : undefined}
                />
              )}
              {notes}
            </div>
          )
        })}
      </div>
      {children}
      {errors.root && (
        <p role="alert" className="rounded-md bg-danger-soft px-3 py-2 text-danger">
          {errors.root.message}
        </p>
      )}
      <div className="flex justify-end gap-2 pt-1">
        {onCancel && (
          <Button variant="outline" onClick={onCancel}>
            Cancel
          </Button>
        )}
        <Button type="submit" loading={isSubmitting}>
          {submitLabel}
        </Button>
      </div>
    </form>
  )
}

interface FormDialogProps<S extends z.ZodType<FieldValues, FieldValues>> extends Omit<
  FormProps<S>,
  'onCancel'
> {
  open: boolean
  onOpenChange: (open: boolean) => void
  title: string
  description?: string
}

export function FormDialog<S extends z.ZodType<FieldValues, FieldValues>>({
  open,
  onOpenChange,
  title,
  description,
  onSubmit,
  ...form
}: FormDialogProps<S>) {
  return (
    <Dialog open={open} onOpenChange={onOpenChange} title={title} description={description}>
      <SchemaForm
        {...form}
        onCancel={() => onOpenChange(false)}
        onSubmit={async (values) => {
          await onSubmit(values)
          onOpenChange(false)
        }}
      />
    </Dialog>
  )
}
