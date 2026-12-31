import { Download, Plus, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { useNavigate, useParams } from 'react-router'
import { toast } from 'sonner'
import * as z from 'zod'
import { Confirm } from '@/components/shared/confirm'
import { type Column, DataTable } from '@/components/shared/data-table'
import { type Field, FormDialog } from '@/components/shared/form'
import { Details, PageHeader, Panel } from '@/components/shared/page'
import { EmptyState, ErrorState, PageSkeleton } from '@/components/shared/states'
import { StatusBadge } from '@/components/shared/status-badge'
import { Button } from '@/components/ui/button'
import { Tabs } from '@/components/ui/tabs'
import { useAction } from '@/hooks/use-action'
import { useList, useRecord } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import { download, toApiError } from '@/lib/api'
import type { Employee, Named } from '@/types'
import { date, fileSize, label } from '@/utils/format'
import { isoDate, optionalDate, optionalEmail, optionalId, optionalText, text } from '@/utils/schema'
import { SalaryPanel } from './salary-panel'

const statuses = ['active', 'on_leave', 'suspended', 'left'].map((value) => ({ value, label: label(value) }))

const schema = z.object({
  first_name: text(80),
  last_name: text(80),
  email: optionalEmail,
  phone: optionalText(40),
  department_id: optionalId,
  designation_id: optionalId,
  joining_date: isoDate,
  date_of_birth: optionalDate,
  gender: z.string().transform((v) => v || null),
  address: optionalText(),
  emergency_contact_name: optionalText(160),
  emergency_contact_phone: optionalText(40),
})

const defaults = (e: Employee | null, today: string): z.input<typeof schema> => ({
  first_name: e?.first_name ?? '',
  last_name: e?.last_name ?? '',
  email: e?.email ?? '',
  phone: e?.phone ?? '',
  department_id: e?.department_id ?? null,
  designation_id: e?.designation_id ?? null,
  joining_date: e?.joining_date ?? today,
  date_of_birth: e?.date_of_birth ?? '',
  gender: e?.gender ?? '',
  address: e?.address ?? '',
  emergency_contact_name: e?.emergency_contact_name ?? '',
  emergency_contact_phone: e?.emergency_contact_phone ?? '',
})

const fields = (e: Employee | null): Field[] => [
  { name: 'first_name', label: 'First name' },
  { name: 'last_name', label: 'Last name' },
  {
    name: 'department_id',
    label: 'Department',
    type: 'entity',
    url: '/departments',
    valueLabel: e?.department?.name,
    optional: true,
  },
  {
    name: 'designation_id',
    label: 'Designation',
    type: 'entity',
    url: '/designations',
    valueLabel: e?.designation?.name,
    optional: true,
  },
  { name: 'joining_date', label: 'Joining date', type: 'date' },
  { name: 'email', label: 'Email', type: 'email', optional: true },
  { name: 'phone', label: 'Phone', optional: true },
  { name: 'date_of_birth', label: 'Date of birth', type: 'date', optional: true },
  {
    name: 'gender',
    label: 'Gender',
    type: 'select',
    optional: true,
    options: [
      { value: '', label: 'Not set' },
      { value: 'female', label: 'Female' },
      { value: 'male', label: 'Male' },
      { value: 'other', label: 'Other' },
    ],
  },
  { name: 'address', label: 'Address', optional: true },
  { name: 'emergency_contact_name', label: 'Emergency contact', optional: true },
  { name: 'emergency_contact_phone', label: 'Emergency phone', optional: true },
]

const columns: Column<Employee>[] = [
  {
    key: 'employee_code',
    header: 'ID',
    sortable: true,
    cell: (r) => <span className="tabular-nums">{r.employee_code}</span>,
  },
  {
    key: 'first_name',
    header: 'Name',
    sortable: true,
    cell: (r) => <span className="font-medium">{r.full_name}</span>,
  },
  { key: 'department', header: 'Department', secondary: true, cell: (r) => r.department?.name },
  { key: 'designation', header: 'Designation', secondary: true, cell: (r) => r.designation?.name },
  {
    key: 'joining_date',
    header: 'Joined',
    sortable: true,
    secondary: true,
    cell: (r) => date(r.joining_date),
  },
  { key: 'status', header: 'Status', sortable: true, cell: (r) => <StatusBadge status={r.status} /> },
]

export function EmployeesPage() {
  const { can, today } = useSession()
  const { send } = useAction()
  const navigate = useNavigate()
  const [open, setOpen] = useState(false)
  const departments = useList<Named>('/departments', { per_page: '100' })

  return (
    <>
      <PageHeader
        title="Employees"
        actions={
          can('employees.manage') && (
            <Button onClick={() => setOpen(true)}>
              <Plus aria-hidden /> Add employee
            </Button>
          )
        }
      />
      <DataTable
        url="/employees"
        columns={columns}
        searchLabel="Search name, ID, email or phone"
        filters={[
          {
            key: 'department_id',
            label: 'Department',
            options: departments.data?.data.map((d) => ({ value: String(d.id), label: d.name })) ?? [],
          },
          { key: 'status', label: 'Status', options: statuses },
        ]}
        onRowClick={(row) => void navigate(`/employees/${row.id}`)}
        empty={{
          title: 'No employees yet',
          hint: 'Add your first employee to start attendance and payroll.',
        }}
      />
      <FormDialog
        open={open}
        onOpenChange={setOpen}
        title="Add employee"
        description="The employee ID is created for you."
        schema={schema}
        defaults={defaults(null, today)}
        fields={fields(null)}
        submitLabel="Add employee"
        onSubmit={async (values) => {
          const { data } = await send<{ data: Employee }>('post', '/employees', values, 'Employee added')
          await navigate(`/employees/${data.id}`)
        }}
      />
    </>
  )
}

export function EmployeePage() {
  const { id } = useParams()
  const { can, today } = useSession()
  const { send } = useAction()
  const [dialog, setDialog] = useState<'edit' | 'status' | null>(null)
  const { data: employee, error, refetch } = useRecord<Employee>(`/employees/${id}`)
  if (error) return <ErrorState error={error} retry={() => void refetch()} />
  if (!employee) return <PageSkeleton />

  return (
    <>
      <PageHeader
        title={employee.full_name}
        badge={<StatusBadge status={employee.status} />}
        description={[employee.employee_code, employee.designation?.name, employee.department?.name]
          .filter(Boolean)
          .join(', ')}
        actions={
          can('employees.manage') && (
            <>
              <Button variant="outline" onClick={() => setDialog('status')}>
                Change status
              </Button>
              <Button onClick={() => setDialog('edit')}>Edit details</Button>
            </>
          )
        }
      />
      <Tabs
        tabs={[
          { key: 'profile', label: 'Profile', content: <Profile employee={employee} /> },
          can('salaries.manage') && {
            key: 'salary',
            label: 'Salary',
            content: <SalaryPanel employeeId={employee.id} />,
          },
          { key: 'documents', label: 'Documents', content: <Documents employee={employee} /> },
        ]}
      />
      <FormDialog
        key={`edit${dialog}`}
        open={dialog === 'edit'}
        onOpenChange={(o) => !o && setDialog(null)}
        title="Edit details"
        schema={schema}
        defaults={defaults(employee, today)}
        fields={fields(employee)}
        submitLabel="Save changes"
        onSubmit={(values) => send('put', `/employees/${id}`, values, 'Changes saved')}
      />
      <FormDialog
        key={`status${dialog}`}
        open={dialog === 'status'}
        onOpenChange={(o) => !o && setDialog(null)}
        title="Change status"
        description="People who are suspended or have left cannot check in or request leave."
        schema={z
          .object({ status: z.string(), left_on: optionalDate })
          .refine((v) => v.status !== 'left' || v.left_on, {
            path: ['left_on'],
            message: 'Choose their last day',
          })}
        defaults={{ status: employee.status, left_on: employee.left_on ?? '' }}
        fields={[
          { name: 'status', label: 'Status', type: 'select', options: statuses },
          {
            name: 'left_on',
            label: 'Last working day',
            type: 'date',
            optional: true,
            hint: 'Only needed for “Left”. Final pay counts days up to this date.',
          },
        ]}
        submitLabel="Change status"
        onSubmit={(values) => send('put', `/employees/${id}/status`, values, 'Status changed')}
      />
    </>
  )
}

export function MyProfilePage() {
  const { data, error } = useRecord<Employee>('/me/employee')
  if (error) return <ErrorState error={error} />
  if (!data) return <PageSkeleton />
  return (
    <>
      <PageHeader title="My profile" description="Ask HR to correct anything that is out of date." />
      <Profile employee={data} />
    </>
  )
}

function Profile({ employee: e }: { employee: Employee }) {
  return (
    <div className="grid gap-5 lg:grid-cols-2">
      <Panel title="Work">
        <Details
          items={[
            ['Employee ID', e.employee_code],
            ['Joined', date(e.joining_date)],
            ['Department', e.department?.name],
            ['Designation', e.designation?.name],
            ['Status', label(e.status)],
            ['Has a login', e.user_id ? 'Yes' : 'No'],
            ...(e.left_on ? ([['Last day', date(e.left_on)]] as [string, string][]) : []),
          ]}
        />
      </Panel>
      <Panel title="Personal and contact">
        <Details
          items={[
            ['Email', e.email],
            ['Phone', e.phone],
            ['Address', e.address],
            ['Date of birth', date(e.date_of_birth)],
            ['Gender', e.gender && label(e.gender)],
            [
              'Emergency contact',
              [e.emergency_contact_name, e.emergency_contact_phone].filter(Boolean).join(', '),
            ],
          ]}
        />
      </Panel>
    </div>
  )
}

const documentSchema = z.object({
  name: text(120),
  file: z
    .instanceof(File, { message: 'Choose a file' })
    .refine((f) => f.size <= 5 * 1024 * 1024, 'The file is larger than 5 MB'),
})

function Documents({ employee }: { employee: Employee }) {
  const { can } = useSession()
  const { send } = useAction()
  const [open, setOpen] = useState(false)
  const [removing, setRemoving] = useState<{ id: number; name: string } | null>(null)
  const url = `/employees/${employee.id}/documents`

  return (
    <Panel
      title="Documents"
      flush
      actions={
        can('employees.manage') && (
          <Button size="sm" variant="outline" onClick={() => setOpen(true)}>
            <Plus aria-hidden /> Add document
          </Button>
        )
      }
    >
      {employee.documents?.length === 0 ? (
        <EmptyState title="No documents yet">
          Contracts, certificates and ID copies are kept private here.
        </EmptyState>
      ) : (
        <ul>
          {employee.documents?.map((doc) => (
            <li
              key={doc.id}
              className="flex items-center justify-between gap-3 border-b px-4 py-2 last:border-0"
            >
              <span>
                {doc.name} <span className="text-muted-foreground">{fileSize(doc.size)}</span>
              </span>
              <span className="flex gap-1">
                <Button
                  variant="ghost"
                  size="icon"
                  aria-label={`Download ${doc.name}`}
                  onClick={() =>
                    void download(`${url}/${doc.id}`).catch((e) => toast.error(toApiError(e).message))
                  }
                >
                  <Download />
                </Button>
                {can('employees.manage') && (
                  <Button
                    variant="ghost"
                    size="icon"
                    aria-label={`Delete ${doc.name}`}
                    onClick={() => setRemoving(doc)}
                  >
                    <Trash2 />
                  </Button>
                )}
              </span>
            </li>
          ))}
        </ul>
      )}
      <FormDialog
        open={open}
        onOpenChange={setOpen}
        title="Add document"
        schema={documentSchema}
        defaults={{ name: '', file: undefined }}
        fields={[
          { name: 'name', label: 'Name', wide: true },
          {
            name: 'file',
            label: 'File',
            type: 'file',
            accept: '.pdf,.jpg,.jpeg,.png,.docx',
            hint: 'PDF, image or Word file, up to 5 MB.',
            wide: true,
          },
        ]}
        submitLabel="Add document"
        onSubmit={(values) => {
          const body = new FormData()
          body.append('name', values.name)
          body.append('file', values.file)
          return send('post', url, body, 'Document added')
        }}
      />
      <Confirm
        open={removing !== null}
        onOpenChange={(o) => !o && setRemoving(null)}
        title={`Delete ${removing?.name}?`}
        confirmLabel="Delete document"
        danger
        onConfirm={() => send('delete', `${url}/${removing?.id}`, undefined, 'Document deleted')}
      >
        The file is removed for good.
      </Confirm>
    </Panel>
  )
}
