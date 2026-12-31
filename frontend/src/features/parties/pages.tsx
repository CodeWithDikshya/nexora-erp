import { Link, useNavigate, useParams } from 'react-router'
import * as z from 'zod'
import type { Column } from '@/components/shared/data-table'
import { Details, PageHeader, Panel } from '@/components/shared/page'
import { ResourceManager } from '@/components/shared/resource-manager'
import { EmptyState, ErrorState, PageSkeleton } from '@/components/shared/states'
import { StatusBadge } from '@/components/shared/status-badge'
import { useRecord } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import { date, money } from '@/utils/format'
import { optionalEmail, optionalText, text } from '@/utils/schema'

interface Party {
  id: number
  name: string
  contact_person: string | null
  email: string | null
  phone: string | null
  address: string | null
  tax_number: string | null
  is_active: boolean
}

const columns: Column<Party>[] = [
  { key: 'name', header: 'Name', sortable: true, cell: (r) => <span className="font-medium">{r.name}</span> },
  { key: 'contact', header: 'Contact', secondary: true, cell: (r) => r.contact_person },
  { key: 'phone', header: 'Phone', cell: (r) => <span className="tabular-nums">{r.phone}</span> },
  { key: 'address', header: 'Address', secondary: true, cell: (r) => r.address },
  {
    key: 'status',
    header: 'Status',
    cell: (r) => <StatusBadge status={r.is_active ? 'active' : 'inactive'} />,
  },
]
const schema = z.object({
  name: text(160),
  contact_person: optionalText(160),
  email: optionalEmail,
  phone: optionalText(40),
  address: optionalText(),
  tax_number: optionalText(60),
  is_active: z.boolean(),
})
const nameOf = (r: Party) => r.name

function Parties({
  noun,
  url,
  title,
  permission,
  onRowClick,
}: {
  noun: string
  url: string
  title: string
  permission: string
  onRowClick?: (row: Party) => void
}) {
  const { can } = useSession()
  return (
    <>
      <PageHeader title={title} />
      <ResourceManager<Party, typeof schema>
        url={url}
        noun={noun}
        nameOf={nameOf}
        columns={columns}
        searchLabel="Search name, contact, email or phone"
        schema={schema}
        defaults={(r) => ({
          name: r?.name ?? '',
          contact_person: r?.contact_person ?? '',
          email: r?.email ?? '',
          phone: r?.phone ?? '',
          address: r?.address ?? '',
          tax_number: r?.tax_number ?? '',
          is_active: r?.is_active ?? true,
        })}
        fields={[
          { name: 'name', label: 'Name', wide: true },
          { name: 'contact_person', label: 'Contact person', optional: true },
          { name: 'phone', label: 'Phone', optional: true },
          { name: 'email', label: 'Email', type: 'email', optional: true },
          { name: 'tax_number', label: 'PAN or VAT number', optional: true },
          { name: 'address', label: 'Address', optional: true, wide: true },
          { name: 'is_active', label: 'Active', type: 'checkbox' },
        ]}
        canManage={can(permission)}
        onRowClick={onRowClick}
      />
    </>
  )
}

export const SuppliersPage = () => (
  <Parties noun="supplier" url="/suppliers" title="Suppliers" permission="suppliers.manage" />
)

export function CustomersPage() {
  const navigate = useNavigate()
  return (
    <Parties
      noun="customer"
      url="/customers"
      title="Customers"
      permission="customers.manage"
      onRowClick={(row) => void navigate(`/customers/${row.id}`)}
    />
  )
}

interface Summary {
  customer: Party
  billed: string
  paid: string
  outstanding: string
  orders: { id: number; number: string; order_date: string; status: string; total: string }[]
}

export function CustomerPage() {
  const { id } = useParams()
  const { can, currency } = useSession()
  const { data, error } = useRecord<Summary>(`/customers/${id}/summary`)
  if (error) return <ErrorState error={error} />
  if (!data) return <PageSkeleton />
  const { customer } = data

  return (
    <>
      <PageHeader
        title={customer.name}
        badge={<StatusBadge status={customer.is_active ? 'active' : 'inactive'} />}
      />
      <div className="grid gap-5 lg:grid-cols-2">
        <Panel title="Contact">
          <Details
            items={[
              ['Contact person', customer.contact_person],
              ['Phone', customer.phone],
              ['Email', customer.email],
              ['Address', customer.address],
              ['PAN or VAT number', customer.tax_number],
            ]}
          />
        </Panel>
        <Panel title="Account">
          <Details
            items={[
              ['Billed', money(data.billed, currency)],
              ['Paid', money(data.paid, currency)],
              ['Still owed', <strong>{money(data.outstanding, currency)}</strong>],
            ]}
          />
        </Panel>
        <Panel title="Latest orders" flush className="lg:col-span-2">
          {data.orders.length === 0 ? (
            <EmptyState title="No orders yet" />
          ) : (
            <table className="w-full">
              <tbody>
                {data.orders.map((order) => (
                  <tr key={order.id} className="border-b last:border-0">
                    <td className="px-4 py-2.5 font-medium">
                      {can('sales.view') ? (
                        <Link className="hover:underline" to={`/sales-orders/${order.id}`}>
                          {order.number}
                        </Link>
                      ) : (
                        order.number
                      )}
                    </td>
                    <td className="px-4 py-2.5">{date(order.order_date)}</td>
                    <td className="px-4 py-2.5">
                      <StatusBadge status={order.status} />
                    </td>
                    <td className="px-4 py-2.5 text-right tabular-nums">{money(order.total)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </Panel>
      </div>
    </>
  )
}
