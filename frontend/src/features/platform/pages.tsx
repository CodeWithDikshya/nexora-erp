import { Plus } from 'lucide-react'
import { useMemo, useState } from 'react'
import * as z from 'zod'
import { type Column, DataTable } from '@/components/shared/data-table'
import { FormDialog } from '@/components/shared/form'
import { Details, PageHeader, Panel } from '@/components/shared/page'
import { ErrorState, PageSkeleton } from '@/components/shared/states'
import { StatusBadge } from '@/components/shared/status-badge'
import { Button } from '@/components/ui/button'
import { useAction } from '@/hooks/use-action'
import { useRecord } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import type { Named } from '@/types'
import { date, dateTime, money } from '@/utils/format'
import { amount, optionalEmail, password, text } from '@/utils/schema'

interface Overview {
  organizations: number
  active_organizations: number
  users: number
  active_users_30_days: number
  plans: { name: string; organizations: number }[]
}

export function PlatformPage() {
  const { data, error } = useRecord<Overview>('/platform/overview')
  if (error) return <ErrorState error={error} />
  if (!data) return <PageSkeleton />
  return (
    <>
      <PageHeader
        title="Platform overview"
        description="Totals only. Business records stay private to each organization."
      />
      <div className="grid gap-5 lg:grid-cols-2">
        <Panel title="Usage">
          <Details
            items={[
              ['Organizations', String(data.organizations)],
              ['Active organizations', String(data.active_organizations)],
              ['Accounts', String(data.users)],
              ['Signed in during the last 30 days', String(data.active_users_30_days)],
            ]}
          />
        </Panel>
        <Panel title="Active organizations by plan">
          <Details items={data.plans.map((plan) => [plan.name, String(plan.organizations)])} />
        </Panel>
      </div>
    </>
  )
}

interface Organization {
  id: number
  name: string
  status: string
  created_at: string
  users_count: number
  plan: Named | null
}
interface Plan extends Named {
  monthly_price: string
  max_users: number | null
  max_employees: number | null
  is_active: boolean
}

const organizationColumns: Column<Organization>[] = [
  {
    key: 'name',
    header: 'Organization',
    sortable: true,
    cell: (r) => <span className="font-medium">{r.name}</span>,
  },
  { key: 'plan', header: 'Plan', cell: (r) => r.plan?.name },
  { key: 'users', header: 'Users', align: 'right', cell: (r) => r.users_count },
  { key: 'created_at', header: 'Created', sortable: true, secondary: true, cell: (r) => date(r.created_at) },
  { key: 'status', header: 'Status', cell: (r) => <StatusBadge status={r.status} /> },
]
const planId = z.coerce.number().int().positive('Choose a plan')
const createSchema = z.object({
  name: text(160),
  email: optionalEmail,
  currency: z.string().regex(/^[A-Z]{3}$/, 'Three capital letters, such as NPR'),
  timezone: text(64),
  subscription_plan_id: planId,
  admin_name: text(120),
  admin_email: z.email('Enter a valid email'),
  admin_password: password,
})
const organizationStatuses = [
  { value: 'active', label: 'Active' },
  { value: 'suspended', label: 'Suspended' },
]

export function OrganizationsPage() {
  const { send } = useAction()
  const [editing, setEditing] = useState<Organization | 'new' | null>(null)
  const { data: plans } = useRecord<Plan[]>('/platform/plans')
  const planOptions = plans?.map((plan) => ({ value: String(plan.id), label: plan.name })) ?? []
  const current = editing === 'new' ? null : editing
  const close = (open: boolean) => !open && setEditing(null)

  return (
    <>
      <PageHeader
        title="Organizations"
        actions={
          <Button onClick={() => setEditing('new')} disabled={!plans}>
            <Plus aria-hidden /> Add organization
          </Button>
        }
      />
      <DataTable
        url="/platform/organizations"
        columns={organizationColumns}
        searchLabel="Search name or email"
        filters={[{ key: 'status', label: 'Status', options: organizationStatuses }]}
        onRowClick={setEditing}
        empty={{ title: 'No organizations yet' }}
      />
      <FormDialog
        key={editing === 'new' ? 'new' : 'none'}
        open={editing === 'new'}
        onOpenChange={close}
        title="Add organization"
        description="Creates the organization with starting settings and its first admin."
        schema={createSchema}
        defaults={{
          name: '',
          email: '',
          currency: 'NPR',
          timezone: 'Asia/Kathmandu',
          subscription_plan_id: planOptions[0]?.value ?? '',
          admin_name: '',
          admin_email: '',
          admin_password: '',
        }}
        fields={[
          { name: 'name', label: 'Name' },
          { name: 'email', label: 'Email', type: 'email', optional: true },
          { name: 'currency', label: 'Currency' },
          { name: 'timezone', label: 'Time zone' },
          { name: 'subscription_plan_id', label: 'Plan', type: 'select', options: planOptions, wide: true },
          { name: 'admin_name', label: 'Admin name' },
          { name: 'admin_email', label: 'Admin email', type: 'email' },
          { name: 'admin_password', label: 'Admin’s first password', type: 'password', wide: true },
        ]}
        submitLabel="Add organization"
        onSubmit={(values) => send('post', '/platform/organizations', values, 'Organization added')}
      />
      <FormDialog
        key={current?.id ?? 'closed'}
        open={current !== null}
        onOpenChange={close}
        title={current?.name ?? ''}
        schema={z.object({ status: z.string(), subscription_plan_id: planId })}
        defaults={{
          status: current?.status ?? 'active',
          subscription_plan_id: String(current?.plan?.id ?? ''),
        }}
        fields={[
          {
            name: 'status',
            label: 'Status',
            type: 'select',
            options: organizationStatuses,
            hint: 'Members of a suspended organization cannot open it.',
          },
          { name: 'subscription_plan_id', label: 'Plan', type: 'select', options: planOptions },
        ]}
        submitLabel="Save changes"
        onSubmit={(values) => send('put', `/platform/organizations/${current?.id}`, values, 'Changes saved')}
      />
    </>
  )
}

interface Account {
  id: number
  name: string
  email: string
  is_active: boolean
  is_platform_admin: boolean
  last_login_at: string | null
  organizations: string[]
}

export function AccountsPage() {
  const { user } = useSession()
  const { quick } = useAction()
  const columns = useMemo<Column<Account>[]>(
    () => [
      {
        key: 'name',
        header: 'Name',
        sortable: true,
        cell: (r) => <span className="font-medium">{r.name}</span>,
      },
      { key: 'email', header: 'Email', sortable: true, cell: (r) => r.email },
      {
        key: 'organizations',
        header: 'Organizations',
        secondary: true,
        cell: (r) => (r.is_platform_admin ? 'Platform admin' : r.organizations.join(', ')),
      },
      {
        key: 'last_login_at',
        header: 'Last sign-in',
        sortable: true,
        secondary: true,
        cell: (r) => dateTime(r.last_login_at) || 'Never',
      },
      {
        key: 'status',
        header: 'Status',
        cell: (r) => <StatusBadge status={r.is_active ? 'active' : 'inactive'} />,
      },
      {
        key: 'actions',
        header: '',
        align: 'right',
        cell: (r) =>
          r.id !== user.id && (
            <Button
              variant="link"
              size="link"
              onClick={() =>
                void quick(
                  'put',
                  `/platform/accounts/${r.id}`,
                  { is_active: !r.is_active },
                  r.is_active ? 'Account deactivated' : 'Account reactivated',
                )
              }
            >
              {r.is_active ? 'Deactivate' : 'Reactivate'}
            </Button>
          ),
      },
    ],
    [quick, user.id],
  )
  return (
    <>
      <PageHeader
        title="Accounts"
        description="Deactivating an account signs it out of every organization."
      />
      <DataTable
        url="/platform/accounts"
        columns={columns}
        searchLabel="Search name or email"
        empty={{ title: 'No accounts' }}
      />
    </>
  )
}

const limit = z
  .union([z.literal(''), z.string().regex(/^[1-9]\d{0,5}$/, 'Enter a whole number')])
  .transform((v) => (v ? Number(v) : null))
const planSchema = z.object({
  name: text(80),
  monthly_price: amount,
  max_users: limit,
  max_employees: limit,
  is_active: z.boolean(),
})

export function PlansPage() {
  const { send } = useAction()
  const [editing, setEditing] = useState<Plan | 'new' | null>(null)
  const { data: plans, error } = useRecord<Plan[]>('/platform/plans')
  const plan = editing === 'new' ? null : editing
  if (error) return <ErrorState error={error} />
  if (!plans) return <PageSkeleton />
  return (
    <>
      <PageHeader
        title="Plans"
        description="Limits are enforced when users and employees are added."
        actions={
          <Button onClick={() => setEditing('new')}>
            <Plus aria-hidden /> Add plan
          </Button>
        }
      />
      <Panel flush>
        <table className="w-full text-left">
          <thead>
            <tr className="border-b text-[13px] text-muted-foreground">
              {['Plan', 'Monthly price', 'Users', 'Employees', 'Status', ''].map((head) => (
                <th key={head} className="px-4 py-2.5 font-medium">
                  {head}
                </th>
              ))}
            </tr>
          </thead>
          <tbody className="tabular-nums">
            {plans.map((item) => (
              <tr key={item.id} className="border-b last:border-0">
                <td className="px-4 py-2.5 font-medium">{item.name}</td>
                <td className="px-4 py-2.5">{money(item.monthly_price)}</td>
                <td className="px-4 py-2.5">{item.max_users ?? 'No limit'}</td>
                <td className="px-4 py-2.5">{item.max_employees ?? 'No limit'}</td>
                <td className="px-4 py-2.5">
                  <StatusBadge status={item.is_active ? 'active' : 'inactive'} />
                </td>
                <td className="px-4 py-2.5 text-right">
                  <Button variant="link" size="link" onClick={() => setEditing(item)}>
                    Edit
                  </Button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </Panel>
      <FormDialog
        key={editing === 'new' ? 'new' : (plan?.id ?? 'closed')}
        open={editing !== null}
        onOpenChange={(o) => !o && setEditing(null)}
        title={plan ? `Edit ${plan.name}` : 'Add plan'}
        schema={planSchema}
        defaults={{
          name: plan?.name ?? '',
          monthly_price: plan?.monthly_price ?? '',
          max_users: String(plan?.max_users ?? ''),
          max_employees: String(plan?.max_employees ?? ''),
          is_active: plan?.is_active ?? true,
        }}
        fields={[
          { name: 'name', label: 'Name' },
          { name: 'monthly_price', label: 'Monthly price', type: 'decimal' },
          { name: 'max_users', label: 'Most users', optional: true, hint: 'Leave empty for no limit.' },
          {
            name: 'max_employees',
            label: 'Most employees',
            optional: true,
            hint: 'Leave empty for no limit.',
          },
          { name: 'is_active', label: 'Offered to new organizations', type: 'checkbox' },
        ]}
        submitLabel={plan ? 'Save changes' : 'Add plan'}
        onSubmit={(values) =>
          send(
            plan ? 'put' : 'post',
            plan ? `/platform/plans/${plan.id}` : '/platform/plans',
            values,
            plan ? 'Changes saved' : 'Plan added',
          )
        }
      />
    </>
  )
}
