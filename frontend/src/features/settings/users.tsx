import { Plus } from 'lucide-react'
import { useMemo, useState } from 'react'
import * as z from 'zod'
import { type Column, DataTable } from '@/components/shared/data-table'
import { FormDialog } from '@/components/shared/form'
import { PageHeader } from '@/components/shared/page'
import { StatusBadge } from '@/components/shared/status-badge'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/input'
import { useAction } from '@/hooks/use-action'
import { useRecord } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import { dateTime } from '@/utils/format'
import { optionalId, password, text } from '@/utils/schema'

interface Member {
  id: number
  name: string
  email: string
  is_active: boolean
  last_login_at: string | null
  roles: { key: string; name: string }[]
}
interface Role {
  key: string
  name: string
  description: string
}

const roles = z.array(z.string()).min(1, 'Choose at least one role')
const createSchema = z.object({
  name: text(120),
  email: z.email('Enter a valid email'),
  password,
  employee_id: optionalId,
  roles,
})
const editSchema = z.object({ roles, is_active: z.boolean() })

export function UsersPage() {
  const { timezone } = useSession()
  const { send } = useAction()
  const [editing, setEditing] = useState<Member | 'new' | null>(null)
  const { data: options } = useRecord<Role[]>('/roles')
  const member = editing === 'new' ? null : editing
  const columns = useMemo<Column<Member>[]>(
    () => [
      { key: 'name', header: 'Name', cell: (r) => <span className="font-medium">{r.name}</span> },
      { key: 'email', header: 'Email', secondary: true, cell: (r) => r.email },
      { key: 'roles', header: 'Roles', cell: (r) => r.roles.map((role) => role.name).join(', ') },
      {
        key: 'last',
        header: 'Last sign-in',
        secondary: true,
        cell: (r) => dateTime(r.last_login_at, timezone) || 'Never',
      },
      {
        key: 'status',
        header: 'Status',
        cell: (r) => <StatusBadge status={r.is_active ? 'active' : 'inactive'} />,
      },
    ],
    [timezone],
  )
  const roleField = {
    name: 'roles',
    label: 'Roles',
    type: 'custom' as const,
    render: (value: unknown, onChange: (value: unknown) => void) => (
      <RolePicker options={options ?? []} value={value as string[]} onChange={onChange} />
    ),
  }

  return (
    <>
      <PageHeader
        title="Users and roles"
        actions={
          <Button onClick={() => setEditing('new')}>
            <Plus aria-hidden /> Add user
          </Button>
        }
      />
      <DataTable
        url="/users"
        columns={columns}
        searchLabel="Search name or email"
        filters={[
          {
            key: 'role',
            label: 'Role',
            options: options?.map((r) => ({ value: r.key, label: r.name })) ?? [],
          },
        ]}
        onRowClick={setEditing}
        empty={{ title: 'No users yet' }}
      />
      <FormDialog
        key={editing === 'new' ? 'new' : 'closed'}
        open={editing === 'new'}
        onOpenChange={(o) => !o && setEditing(null)}
        title="Add user"
        schema={createSchema}
        defaults={{ name: '', email: '', password: '', employee_id: null, roles: [] }}
        fields={[
          { name: 'name', label: 'Name' },
          { name: 'email', label: 'Email', type: 'email' },
          {
            name: 'password',
            label: 'First password',
            type: 'password',
            hint: 'Give it to them in person. They can change it after signing in.',
          },
          {
            name: 'employee_id',
            label: 'Employee record',
            type: 'entity',
            url: '/employees',
            optional: true,
            hint: 'Lets them check in, request leave and see payslips.',
          },
          roleField,
        ]}
        submitLabel="Add user"
        onSubmit={(values) => send('post', '/users', values, 'User added')}
      />
      <FormDialog
        key={member?.id ?? 'none'}
        open={member !== null}
        onOpenChange={(o) => !o && setEditing(null)}
        title={member?.name ?? ''}
        description={member?.email}
        schema={editSchema}
        defaults={{ roles: member?.roles.map((r) => r.key) ?? [], is_active: member?.is_active ?? true }}
        fields={[
          roleField,
          { name: 'is_active', label: 'Can sign in to this organization', type: 'checkbox', wide: true },
        ]}
        submitLabel="Save changes"
        onSubmit={(values) => send('put', `/users/${member?.id}`, values, 'Changes saved')}
      />
    </>
  )
}

function RolePicker({
  options,
  value,
  onChange,
}: {
  options: Role[]
  value: string[]
  onChange: (value: string[]) => void
}) {
  return (
    <div className="divide-y rounded-md border">
      {options.map((role) => (
        <label key={role.key} className="flex items-start gap-3 px-3 py-2">
          <Checkbox
            className="mt-0.5"
            checked={value.includes(role.key)}
            onChange={(e) =>
              onChange(e.target.checked ? [...value, role.key] : value.filter((key) => key !== role.key))
            }
          />
          <span>
            {role.name}
            <span className="block text-[13px] text-muted-foreground">{role.description}</span>
          </span>
        </label>
      ))}
    </div>
  )
}
