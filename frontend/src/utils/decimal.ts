/** Exact subtraction and comparison for decimal strings with up to three places. Used for hints and defaults only. */
const SCALE = 3

function scaled(value: string): bigint {
  const negative = value.startsWith('-')
  const [whole = '0', fraction = ''] = value.replace('-', '').split('.')
  const units = BigInt((whole || '0') + fraction.padEnd(SCALE, '0').slice(0, SCALE))
  return negative ? -units : units
}

export function subtract(a: string, b: string, places = 2): string {
  const difference = scaled(a) - scaled(b)
  const digits = (difference < 0n ? -difference : difference).toString().padStart(SCALE + 1, '0')
  const text = `${digits.slice(0, -SCALE)}.${digits.slice(-SCALE)}`.slice(
    0,
    places === SCALE ? undefined : places - SCALE,
  )
  return difference < 0n ? `-${text}` : text
}

export const isPositive = (value: string) => scaled(value) > 0n
export const isGreater = (a: string, b: string) => scaled(a) > scaled(b)
