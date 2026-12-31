import * as z from 'zod'

/** Shared Zod pieces. The server repeats every one of these checks. */
export const text = (max = 255) =>
  z.string().trim().min(1, 'Required').max(max, `Use at most ${max} characters`)
export const optionalText = (max = 255) =>
  z
    .string()
    .trim()
    .max(max, `Use at most ${max} characters`)
    .nullish()
    .transform((v) => v || null)
export const optionalEmail = z
  .union([z.literal(''), z.email('Enter a valid email')])
  .nullish()
  .transform((v) => v || null)
export const isoDate = z.string().regex(/^\d{4}-\d{2}-\d{2}$/, 'Choose a date')
export const optionalDate = z
  .union([z.literal(''), isoDate])
  .nullish()
  .transform((v) => v || null)
export const amount = z
  .string()
  .trim()
  .regex(/^\d{1,10}(\.\d{1,2})?$/, 'Enter an amount, such as 1250.50')
export const positiveAmount = amount.refine((v) => /[1-9]/.test(v), 'Must be more than zero')
export const qty = z
  .string()
  .trim()
  .regex(/^\d{1,7}(\.\d{1,3})?$/, 'Enter a quantity')
  .refine((v) => /[1-9]/.test(v), 'Must be more than zero')
export const percent = z
  .string()
  .trim()
  .regex(/^\d{1,3}(\.\d{1,3})?$/, 'Enter a percentage')
  .refine((v) => Number(v) <= 100, 'At most 100')
export const id = z.number({ error: 'Choose one' }).int().positive('Choose one')
export const optionalId = z
  .number()
  .int()
  .nullish()
  .transform((v) => v ?? null)
export const wholeNumber = (min: number, max: number) =>
  z.coerce
    .number({ error: 'Enter a number' })
    .int('Use a whole number')
    .min(min, `At least ${min}`)
    .max(max, `At most ${max}`)
export const password = z
  .string()
  .min(10, 'Use at least 10 characters')
  .regex(/[A-Za-z]/, 'Include a letter')
  .regex(/\d/, 'Include a number')
