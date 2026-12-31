import * as z from 'zod'
import type { Column } from '@/components/shared/data-table'
import { SchemaForm } from '@/components/shared/form'
import { PageHeader, Panel } from '@/components/shared/page'
import { ResourceManager } from '@/components/shared/resource-manager'
import { ErrorState, PageSkeleton } from '@/components/shared/states'
import { StatusBadge } from '@/components/shared/status-badge'
import { Checkbox } from '@/components/ui/input'
import { Tabs } from '@/components/ui/tabs'
import { useAction } from '@/hooks/use-action'
import { useRecord } from '@/hooks/use-list'
import type { Named } from '@/types'
import { quantity } from '@/utils/format'
import { optionalEmail, optionalText, percent, text, wholeNumber } from '@/utils/schema'

const months = [
  'January',
  'February',
  'March',
  'April',
  'May',
  'June',
  'July',
  'August',
  'September',
  'October',
  'November',
  'December',
].map((label, i) => ({ value: String(i + 1), label }))
const zones = Intl.supportedValuesOf('timeZone')

export function SettingsPage() {
  return (
    <>
      <PageHeader title="Settings" />
      <Tabs
        tabs={[
          { key: 'organization', label: 'Organization', content: <Organization /> },
          { key: 'hours', label: 'Working hours', content: <WorkingHours /> },
          {
            key: 'departments',
            label: 'Departments',
            content: <Groups url="/departments" noun="department" />,
          },
          {
            key: 'designations',
            label: 'Designations',
            content: <Groups url="/designations" noun="designation" />,
          },
          { key: 'tax', label: 'Tax rates', content: <TaxRates /> },
        ]}
      />
    </>
  )
}

const organizationSchema = z.object({
  name: text(160),
  email: optionalEmail,
  phone: optionalText(40),
  address: optionalText(),
  tax_number: optionalText(60),
  currency: z.string().regex(/^[A-Z]{3}$/, 'Three capital letters, such as NPR'),
  timezone: z.string(),
  fiscal_year_start_month: wholeNumber(1, 12),
  fiscal_year_start_day: wholeNumber(1, 28),
  invoice_due_days: wholeNumber(0, 365),
  allow_self_approval: z.boolean(),
})

function Organization() {
  const { send } = useAction()
  const { data, error } = useRecord<z.input<typeof organizationSchema>>('/settings/organization')
  if (error) return <ErrorState error={error} />
  if (!data) return <PageSkeleton />
  // The server may use an older name for the same zone, so whatever is saved stays in the list.
  const options = [...new Set([data.timezone, ...zones])].map((zone) => ({
    value: zone,
    label: zone.replace(/_/g, ' '),
  }))
  return (
    <Panel className="max-w-3xl">
      <SchemaForm
        schema={organizationSchema}
        defaults={{
          ...data,
          email: data.email ?? '',
          phone: data.phone ?? '',
          address: data.address ?? '',
          tax_number: data.tax_number ?? '',
        }}
        fields={[
          { name: 'name', label: 'Name' },
          { name: 'email', label: 'Email', type: 'email', optional: true },
          { name: 'phone', label: 'Phone', optional: true },
          { name: 'address', label: 'Address', optional: true },
          { name: 'tax_number', label: 'PAN or VAT number', optional: true, hint: 'Printed on invoices.' },
          { name: 'currency', label: 'Currency' },
          { name: 'timezone', label: 'Time zone', type: 'select', options },
          { name: 'invoice_due_days', label: 'Days until an invoice is due', type: 'number' },
          {
            name: 'fiscal_year_start_month',
            label: 'Fiscal year starts in',
            type: 'select',
            options: months,
          },
          {
            name: 'fiscal_year_start_day',
            label: 'On day',
            type: 'number',
            hint: 'Document numbers restart on this date.',
          },
          {
            name: 'allow_self_approval',
            label: 'Let people approve their own requests',
            type: 'checkbox',
            wide: true,
            hint: 'For organizations with one admin. The audit log marks each self-approval.',
          },
        ]}
        submitLabel="Save settings"
        onSubmit={(values) => send('put', '/settings/organization', values, 'Settings saved')}
      />
    </Panel>
  )
}

const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']
const clock = z.string().regex(/^\d{2}:\d{2}$/, 'Enter a time')
const scheduleSchema = z.object({
  start_time: clock,
  end_time: clock,
  grace_minutes: wholeNumber(0, 120),
  break_minutes: wholeNumber(0, 180),
  working_days: z.array(z.number()).min(1, 'Choose at least one day'),
})

function WorkingHours() {
  const { send } = useAction()
  const { data, error } = useRecord<z.input<typeof scheduleSchema>>('/settings/work-schedule')
  if (error) return <ErrorState error={error} />
  if (!data) return <PageSkeleton />
  return (
    <Panel className="max-w-3xl">
      <SchemaForm
        schema={scheduleSchema}
        defaults={{ ...data, start_time: data.start_time.slice(0, 5), end_time: data.end_time.slice(0, 5) }}
        fields={[
          { name: 'start_time', label: 'Day starts', type: 'time' },
          { name: 'end_time', label: 'Day ends', type: 'time' },
          { name: 'grace_minutes', label: 'Minutes before someone is late', type: 'number' },
          {
            name: 'break_minutes',
            label: 'Unpaid break, in minutes',
            type: 'number',
            hint: 'Taken off shifts longer than five hours.',
          },
          {
            name: 'working_days',
            label: 'Working days',
            type: 'custom',
            render: (value, onChange) => (
              <div className="flex flex-wrap gap-x-5 gap-y-2">
                {days.map((day, index) => {
                  const chosen = value as number[]
                  return (
                    <label key={day} className="flex items-center gap-2">
                      <Checkbox
                        checked={chosen.includes(index)}
                        onChange={(e) =>
                          onChange(
                            e.target.checked ? [...chosen, index].sort() : chosen.filter((d) => d !== index),
                          )
                        }
                      />
                      {day}
                    </label>
                  )
                })}
              </div>
            ),
          },
        ]}
        submitLabel="Save working hours"
        onSubmit={(values) => send('put', '/settings/work-schedule', values, 'Working hours saved')}
      />
    </Panel>
  )
}

interface Group extends Named {
  description: string | null
  employees_count: number
}
const nameOf = (r: Named) => r.name
const groupColumns: Column<Group>[] = [
  { key: 'name', header: 'Name', sortable: true, cell: (r) => <span className="font-medium">{r.name}</span> },
  { key: 'description', header: 'Description', secondary: true, cell: (r) => r.description },
  { key: 'count', header: 'Employees', align: 'right', cell: (r) => r.employees_count },
]
const groupSchema = z.object({ name: text(120), description: optionalText() })
const Groups = ({ url, noun }: { url: string; noun: string }) => (
  <ResourceManager<Group, typeof groupSchema>
    url={url}
    noun={noun}
    nameOf={nameOf}
    columns={groupColumns}
    schema={groupSchema}
    defaults={(r) => ({ name: r?.name ?? '', description: r?.description ?? '' })}
    fields={[
      { name: 'name', label: 'Name', wide: true },
      { name: 'description', label: 'Description', optional: true, wide: true },
    ]}
    canManage
  />
)

interface TaxRate extends Named {
  rate: string
  is_active: boolean
}
const taxColumns: Column<TaxRate>[] = [
  { key: 'name', header: 'Name', sortable: true, cell: (r) => <span className="font-medium">{r.name}</span> },
  { key: 'rate', header: 'Rate', align: 'right', cell: (r) => `${quantity(r.rate)}%` },
  {
    key: 'status',
    header: 'Status',
    cell: (r) => <StatusBadge status={r.is_active ? 'active' : 'inactive'} />,
  },
]
const taxSchema = z.object({ name: text(120), rate: percent, is_active: z.boolean() })
const TaxRates = () => (
  <ResourceManager<TaxRate, typeof taxSchema>
    url="/tax-rates"
    noun="tax rate"
    nameOf={nameOf}
    columns={taxColumns}
    schema={taxSchema}
    defaults={(r) => ({ name: r?.name ?? '', rate: r?.rate ?? '', is_active: r?.is_active ?? true })}
    fields={[
      { name: 'name', label: 'Name' },
      {
        name: 'rate',
        label: 'Rate in percent',
        type: 'decimal',
        hint: 'Invoices already made keep the old rate.',
      },
      { name: 'is_active', label: 'Active', type: 'checkbox' },
    ]}
    canManage
  />
)
