import { Plus, Trash2 } from 'lucide-react'
import {
  type Control,
  Controller,
  type FieldArrayPath,
  type FieldErrors,
  type FieldValues,
  type Path,
  useFieldArray,
  type UseFormRegister,
} from 'react-hook-form'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { cn } from '@/lib/utils'
import type { Product } from '@/types'
import { EntitySelect } from './entity-select'

export interface Line {
  product_id: number | null
  description?: string
  quantity: string
  unit_price?: string
  discount_percent?: string
  tax_rate_id?: number | null
  /** Names for the pickers while editing. Not sent. */
  product_name?: string
  tax_name?: string
}

interface LineEditorProps<T extends FieldValues> {
  control: Control<T, unknown, never>
  register: UseFormRegister<T>
  errors: FieldErrors<T>
  /** Which columns this document needs. */
  show: { description?: boolean; price?: boolean; discount?: boolean; tax?: boolean }
  blank: Line
  onProduct?: (index: number, product: Product) => void
}

/** Rows of products with quantities, and prices where the document sets them. */
export function LineEditor<T extends FieldValues>({
  control,
  register,
  errors,
  show,
  blank,
  onProduct,
}: LineEditorProps<T>) {
  const { fields, append, remove } = useFieldArray({ control, name: 'items' as FieldArrayPath<T> })
  const rowErrors = errors.items as unknown as
    (Record<string, { message?: string } | undefined> | undefined)[] | undefined
  const name = (index: number, key: keyof Line) => `items.${index}.${key}` as Path<T>
  const cell = (index: number, key: keyof Line, label: string, className: string, text?: boolean) => {
    const error = rowErrors?.[index]?.[key]?.message
    return (
      <div className={cn('space-y-1', className)}>
        <span className="block text-xs text-muted-foreground md:hidden">{label}</span>
        <Input
          {...register(name(index, key))}
          aria-label={`${label}, line ${index + 1}`}
          inputMode={text ? undefined : 'decimal'}
          aria-invalid={error ? true : undefined}
          className={text ? undefined : 'text-right'}
        />
        {error && <span className="block text-xs text-danger">{error}</span>}
      </div>
    )
  }

  return (
    <fieldset className="rounded-lg border bg-surface">
      <legend className="sr-only">Items</legend>
      <div
        className="hidden gap-2 border-b px-4 py-2.5 text-[13px] text-muted-foreground md:flex"
        aria-hidden
      >
        <span className="min-w-0 flex-[3]">Product</span>
        {show.description && <span className="min-w-0 flex-[3]">Description</span>}
        <span className="w-24 text-right">Quantity</span>
        {show.price && <span className="w-28 text-right">Unit price</span>}
        {show.discount && <span className="w-24 text-right">Discount %</span>}
        {show.tax && <span className="w-32">Tax</span>}
        <span className="w-9" />
      </div>
      {fields.map((field, index) => {
        const line = field as unknown as Line
        const productError = rowErrors?.[index]?.product_id?.message
        return (
          <div
            key={field.id}
            className="flex flex-wrap items-start gap-2 border-b px-4 py-2.5 md:flex-nowrap"
          >
            <div className="w-full min-w-0 md:w-auto md:flex-[3]">
              <Controller
                control={control}
                name={name(index, 'product_id')}
                render={({ field: input }) => (
                  <EntitySelect<Product>
                    aria-label={`Product, line ${index + 1}`}
                    url="/products"
                    params={{ is_active: '1' }}
                    value={input.value as number | null}
                    valueLabel={line.product_name}
                    placeholder="Choose product"
                    clearable={show.description}
                    invalid={Boolean(productError)}
                    onChange={(value, product) => {
                      input.onChange(value)
                      if (product) onProduct?.(index, product)
                    }}
                  />
                )}
              />
              {productError && <span className="block text-xs text-danger">{productError}</span>}
            </div>
            {show.description &&
              cell(index, 'description', 'Description', 'w-full min-w-0 md:w-auto md:flex-[3]', true)}
            {cell(index, 'quantity', 'Quantity', 'w-24')}
            {show.price && cell(index, 'unit_price', 'Unit price', 'w-28')}
            {show.discount && cell(index, 'discount_percent', 'Discount %', 'w-24')}
            {show.tax && (
              <div className="w-32 space-y-1">
                <span className="block text-xs text-muted-foreground md:hidden">Tax</span>
                <Controller
                  control={control}
                  name={name(index, 'tax_rate_id')}
                  render={({ field: input }) => (
                    <EntitySelect
                      aria-label={`Tax, line ${index + 1}`}
                      url="/tax-rates"
                      value={input.value as number | null}
                      valueLabel={line.tax_name}
                      placeholder="No tax"
                      clearable
                      onChange={input.onChange}
                    />
                  )}
                />
              </div>
            )}
            <Button
              variant="ghost"
              size="icon"
              className="ml-auto self-end md:self-auto"
              aria-label={`Remove line ${index + 1}`}
              disabled={fields.length === 1}
              onClick={() => remove(index)}
            >
              <Trash2 />
            </Button>
          </div>
        )
      })}
      <div className="px-4 py-2.5">
        <Button variant="outline" size="sm" onClick={() => append(blank as never)}>
          <Plus aria-hidden /> Add line
        </Button>
      </div>
    </fieldset>
  )
}

/** Finds the first message the server sent about a line, for the note above the save button. */
export function lineMessage(fields: Record<string, string>): string | null {
  const entry = Object.entries(fields).find(([key]) => key.startsWith('items.'))
  if (!entry) return null
  const line = Number(entry[0].split('.')[1]) + 1
  return `Line ${line}: ${entry[1]}`
}
