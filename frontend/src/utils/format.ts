const groups = new Intl.NumberFormat('en-IN')

/** "1234567.5" becomes "12,34,567.50", grouping digits without turning the amount into a float. */
export function money(value: string | null | undefined, currency?: string): string {
  if (value === null || value === undefined || value === '') return ''
  const [whole = '0', fraction = ''] = value.replace('-', '').split('.')
  const text = `${value.startsWith('-') ? '−' : ''}${groups.format(BigInt(whole))}.${fraction.padEnd(2, '0').slice(0, 2)}`
  return currency ? `${currency} ${text}` : text
}

/** "12.500" becomes "12.5" and "4.000" becomes "4". */
export function quantity(value: string | null | undefined): string {
  if (!value) return '0'
  const [whole = '0', fraction = ''] = value.split('.')
  const rest = fraction.replace(/0+$/, '')
  const sign = whole.startsWith('-') ? '−' : ''
  return `${sign}${groups.format(BigInt(whole.replace('-', '')))}${rest ? `.${rest}` : ''}`
}

/** Calendar dates have no time zone, so they are read as they are written. */
export function date(value: string | null | undefined): string {
  if (!value) return ''
  return new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
  }).format(new Date(`${value.slice(0, 10)}T00:00:00Z`))
}

export function dateTime(value: string | null | undefined, timeZone?: string): string {
  if (!value) return ''
  return new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
    timeZone,
  }).format(new Date(value))
}

export function time(value: string | null | undefined, timeZone?: string): string {
  if (!value) return ''
  return new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', timeZone }).format(
    new Date(value),
  )
}

export function duration(minutes: number): string {
  if (!minutes) return '0m'
  const hours = Math.floor(minutes / 60)
  return [hours && `${hours}h`, minutes % 60 && `${minutes % 60}m`].filter(Boolean).join(' ')
}

export function monthName(value: string): string {
  return new Intl.DateTimeFormat('en-GB', { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(
    new Date(`${value}-01T00:00:00Z`),
  )
}

/** "partially_paid" becomes "Partially paid". */
export function label(value: string): string {
  const words = value.replace(/[_.]/g, ' ')
  return words.charAt(0).toUpperCase() + words.slice(1)
}

export function fileSize(bytes: number): string {
  return bytes < 1024 * 1024
    ? `${Math.max(1, Math.round(bytes / 1024))} KB`
    : `${(bytes / 1024 / 1024).toFixed(1)} MB`
}
