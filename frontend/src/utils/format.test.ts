import { date, duration, money, quantity } from './format'
import { isGreater, subtract } from './decimal'

describe('money', () => {
  it('groups digits in lakhs and always shows two decimals', () => {
    expect(money('1234567.5')).toBe('12,34,567.50')
    expect(money('0')).toBe('0.00')
    expect(money('-450.00', 'NPR')).toBe('NPR −450.00')
  })

  it('keeps every digit of amounts too large for a float', () => {
    expect(money('9007199254740993.01')).toBe('9,00,71,99,25,47,40,993.01')
  })
})

describe('quantity', () => {
  it('drops only the zeros after the decimal point', () => {
    expect(quantity('10.000')).toBe('10')
    expect(quantity('12.500')).toBe('12.5')
    expect(quantity('-3.000')).toBe('−3')
  })
})

describe('dates and times', () => {
  it('reads a calendar date without shifting it to another day', () => {
    expect(date('2026-07-17')).toBe('17 Jul 2026')
  })

  it('writes minutes as hours and minutes', () => {
    expect(duration(485)).toBe('8h 5m')
    expect(duration(0)).toBe('0m')
  })
})

describe('decimal strings', () => {
  it('subtracts exactly', () => {
    expect(subtract('0.30', '0.10')).toBe('0.20')
    expect(subtract('5.00', '7.25')).toBe('-2.25')
    expect(subtract('10.000', '2.500', 3)).toBe('7.500')
  })

  it('compares by value, not as text', () => {
    expect(isGreater('10', '9')).toBe(true)
    expect(isGreater('9.00', '9')).toBe(false)
  })
})
