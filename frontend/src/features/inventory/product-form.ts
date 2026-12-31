import * as z from 'zod'
import type { Field } from '@/components/shared/form'
import type { Product } from '@/types'
import { isGreater } from '@/utils/decimal'
import { quantity } from '@/utils/format'
import { amount, optionalId, optionalText, text } from '@/utils/schema'

export const productSchema = z.object({
  name: text(160),
  sku: optionalText(60),
  product_category_id: optionalId,
  tax_rate_id: optionalId,
  unit: text(20),
  purchase_price: amount,
  selling_price: amount,
  reorder_level: z
    .string()
    .trim()
    .regex(/^\d{1,9}(\.\d{1,3})?$/, 'Enter a number'),
  description: optionalText(2000),
  is_active: z.boolean(),
})

export const productDefaults = (p: Product | null): z.input<typeof productSchema> => ({
  name: p?.name ?? '',
  sku: p?.sku ?? '',
  product_category_id: p?.product_category_id ?? null,
  tax_rate_id: p?.tax_rate_id ?? null,
  unit: p?.unit ?? 'pcs',
  purchase_price: p?.purchase_price ?? '',
  selling_price: p?.selling_price ?? '',
  reorder_level: p ? quantity(p.reorder_level).replace(/,/g, '') : '0',
  description: p?.description ?? '',
  is_active: p?.is_active ?? true,
})

export const productFields = (p: Product | null): Field[] => [
  { name: 'name', label: 'Name', wide: true },
  { name: 'sku', label: 'SKU', optional: true, hint: p ? undefined : 'Leave empty to create one.' },
  {
    name: 'product_category_id',
    label: 'Category',
    type: 'entity',
    url: '/product-categories',
    valueLabel: p?.category?.name,
    optional: true,
  },
  { name: 'purchase_price', label: 'Purchase price', type: 'decimal' },
  { name: 'selling_price', label: 'Selling price, before tax', type: 'decimal' },
  {
    name: 'tax_rate_id',
    label: 'Tax',
    type: 'entity',
    url: '/tax-rates',
    valueLabel: p?.tax_rate?.name,
    optional: true,
  },
  { name: 'unit', label: 'Unit' },
  {
    name: 'reorder_level',
    label: 'Reorder level',
    type: 'decimal',
    hint: 'You are told when stock reaches this. 0 turns it off.',
  },
  { name: 'is_active', label: 'Active', type: 'checkbox' },
  { name: 'description', label: 'Description', type: 'textarea', optional: true },
]

export const isLow = (p: Product) =>
  p.reorder_level !== '0.000' && !isGreater(p.on_hand ?? '0', p.reorder_level)
