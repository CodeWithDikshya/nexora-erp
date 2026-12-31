import { visibleNavigation } from './navigation'

const labels = (permissions: string[], employee = false, organization = true, platform = false) =>
  visibleNavigation((p) => permissions.includes(p), employee, organization, platform).flatMap((group) =>
    group.items.map((item) => item.label),
  )

describe('visibleNavigation', () => {
  it('shows an employee only self-service pages', () => {
    expect(labels([], true)).toEqual(['Dashboard', 'Reports', 'Attendance', 'Leave', 'My payslips'])
  })

  it('adds a page when the permission is there', () => {
    expect(labels(['invoices.view'])).toContain('Invoices')
    expect(labels([])).not.toContain('Invoices')
  })

  it('gives a platform admin with no organization only the platform pages', () => {
    expect(labels([], false, false, true)).toEqual([
      'Platform overview',
      'Organizations',
      'Accounts',
      'Plans',
    ])
  })
})
