import { Paperclip, Plus } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import * as z from 'zod'
import { type Column, DataTable } from '@/components/shared/data-table'
import { PaymentDialog, Payments } from '@/components/shared/document'
import { type Field, FormDialog } from '@/components/shared/form'
import { Details, PageHeader } from '@/components/shared/page'
import { ResourceManager } from '@/components/shared/resource-manager'
import { PageSkeleton } from '@/components/shared/states'
import { StatusBadge } from '@/components/shared/status-badge'
import { Button } from '@/components/ui/button'
import { Dialog } from '@/components/ui/dialog'
import { Tabs } from '@/components/ui/tabs'
import { useAction } from '@/hooks/use-action'
import { useList, useRecord } from '@/hooks/use-list'
import { useSession } from '@/hooks/use-session'
import { download, toApiError } from '@/lib/api'
import type { Expense, Named } from '@/types'
import { subtract } from '@/utils/decimal'
import { date, label, money } from '@/utils/format'
import { id, isoDate, optionalText, positiveAmount, text } from '@/utils/schema'

const statuses = ['pending', 'approved', 'rejected', 'paid'].map((value) => ({ value, label: label(value) }))
const schema = z.object({
  expense_category_id: id,
  amount: positiveAmount,
  expense_date: isoDate,
  description: text(500),
  attachment: z
    .instanceof(File)
    .refine((f) => f.size <= 5 * 1024 * 1024, 'The file is larger than 5 MB')
    .nullish(),
})
const fields = (e: Expense | null): Field[] => [
  {
    name: 'expense_category_id',
    label: 'Category',
    type: 'entity',
    url: '/expense-categories',
    valueLabel: e?.category?.name,
  },
  { name: 'amount', label: 'Amount', type: 'decimal' },
  { name: 'expense_date', label: 'Date', type: 'date' },
  {
    name: 'attachment',
    label: 'Receipt',
    type: 'file',
    accept: '.pdf,.jpg,.jpeg,.png',
    optional: true,
    hint: e?.attachment_name ? `Replaces ${e.attachment_name}` : 'PDF or image, up to 5 MB.',
  },
  { name: 'description', label: 'What was it for?', type: 'textarea' },
]
const toBody = (values: z.output<typeof schema>, method?: string) => {
  const body = new FormData()
  if (method) body.append('_method', method) // PHP only reads uploaded files from POST requests
  for (const [key, value] of Object.entries(values))
    if (value !== null && value !== undefined) body.append(key, value instanceof File ? value : String(value))
  return body
}

const columns: Column<Expense>[] = [
  {
    key: 'number',
    header: 'Expense',
    sortable: true,
    cell: (r) => <span className="font-medium">{r.number}</span>,
  },
  {
    key: 'description',
    header: 'Description',
    cell: (r) => <span className="line-clamp-1">{r.description}</span>,
  },
  { key: 'category', header: 'Category', secondary: true, cell: (r) => r.category?.name },
  { key: 'expense_date', header: 'Date', sortable: true, secondary: true, cell: (r) => date(r.expense_date) },
  { key: 'amount', header: 'Amount', align: 'right', sortable: true, cell: (r) => money(r.amount) },
  { key: 'status', header: 'Status', cell: (r) => <StatusBadge status={r.status} /> },
]

export function ExpensesPage() {
  const { can } = useSession()
  return (
    <>
      <PageHeader title="Expenses" />
      <Tabs
        tabs={[
          { key: 'expenses', label: 'Expenses', content: <ExpenseList /> },
          {
            key: 'categories',
            label: 'Categories',
            content: <Categories canManage={can('expenses.create')} />,
          },
        ]}
      />
    </>
  )
}

function ExpenseList() {
  const { can, today } = useSession()
  const { send } = useAction()
  const [adding, setAdding] = useState(false)
  const [openId, setOpenId] = useState<number | null>(null)
  const categories = useList<Named>('/expense-categories', { per_page: '100' })
  return (
    <>
      <DataTable
        url="/expenses"
        columns={columns}
        searchLabel="Search number or description"
        filters={[
          { key: 'status', label: 'Status', options: statuses },
          {
            key: 'expense_category_id',
            label: 'Category',
            options: categories.data?.data.map((c) => ({ value: String(c.id), label: c.name })) ?? [],
          },
        ]}
        dateRange
        onRowClick={(row) => setOpenId(row.id)}
        empty={{ title: 'No expenses yet' }}
        toolbar={
          can('expenses.create') && (
            <Button size="sm" className="ml-auto" onClick={() => setAdding(true)}>
              <Plus aria-hidden /> Add expense
            </Button>
          )
        }
      />
      <FormDialog
        open={adding}
        onOpenChange={setAdding}
        title="Add expense"
        description="It goes to an admin for approval before it can be paid."
        schema={schema}
        defaults={{
          expense_category_id: undefined,
          amount: '',
          expense_date: today,
          description: '',
          attachment: null,
        }}
        fields={fields(null)}
        submitLabel="Add expense"
        onSubmit={(values) => send('post', '/expenses', toBody(values), 'Expense added')}
      />
      <Dialog open={openId !== null} onOpenChange={(o) => !o && setOpenId(null)} title="Expense">
        {openId !== null && <ExpenseDetails id={openId} />}
      </Dialog>
    </>
  )
}

function ExpenseDetails({ id }: { id: number }) {
  const { can, user, currency } = useSession()
  const { send, quick } = useAction()
  const [dialog, setDialog] = useState<'edit' | 'reject' | 'pay' | null>(null)
  const { data: expense } = useRecord<Expense>(`/expenses/${id}`)
  if (!expense) return <PageSkeleton />
  const close = (open: boolean) => !open && setDialog(null)

  return (
    <div className="space-y-4">
      <Details
        items={[
          ['Number', expense.number],
          ['Status', <StatusBadge status={expense.status} />],
          ['Amount', <strong>{money(expense.amount, currency)}</strong>],
          ['Date', date(expense.expense_date)],
          ['Category', expense.category?.name],
          ['Entered by', expense.created_by],
          ['Description', expense.description],
          ...(expense.review_note ? ([['Reviewer’s note', expense.review_note]] as [string, string][]) : []),
        ]}
      />
      {expense.attachment_name && (
        <Button
          variant="outline"
          size="sm"
          onClick={() =>
            void download(`/expenses/${id}/attachment`).catch((e) => toast.error(toApiError(e).message))
          }
        >
          <Paperclip aria-hidden /> {expense.attachment_name}
        </Button>
      )}
      {(expense.payments?.length ?? 0) > 0 && <Payments items={expense.payments!} />}
      <div className="flex flex-wrap justify-end gap-2">
        {['pending', 'rejected'].includes(expense.status) &&
          expense.created_by_id === user.id &&
          can('expenses.create') && (
            <Button variant="outline" onClick={() => setDialog('edit')}>
              Edit
            </Button>
          )}
        {expense.status === 'pending' && can('expenses.approve') && (
          <>
            <Button variant="danger" onClick={() => setDialog('reject')}>
              Reject
            </Button>
            <Button
              onClick={() =>
                void quick('post', `/expenses/${id}/review`, { approve: true }, 'Expense approved')
              }
            >
              Approve expense
            </Button>
          </>
        )}
        {expense.status === 'approved' && can('expenses.pay') && (
          <Button onClick={() => setDialog('pay')}>Record payment</Button>
        )}
      </div>
      <FormDialog
        key={`e${dialog}`}
        open={dialog === 'edit'}
        onOpenChange={close}
        title="Edit expense"
        schema={schema}
        defaults={{
          expense_category_id: expense.expense_category_id,
          amount: expense.amount,
          expense_date: expense.expense_date,
          description: expense.description,
          attachment: null,
        }}
        fields={fields(expense)}
        submitLabel="Save changes"
        onSubmit={(values) => send('post', `/expenses/${id}`, toBody(values, 'PUT'), 'Changes saved')}
      />
      <FormDialog
        key={`r${dialog}`}
        open={dialog === 'reject'}
        onOpenChange={close}
        title="Reject this expense?"
        schema={z.object({ note: text(500) })}
        defaults={{ note: '' }}
        fields={[{ name: 'note', label: 'Why is it rejected?', type: 'textarea' }]}
        submitLabel="Reject expense"
        onSubmit={(values) =>
          send('post', `/expenses/${id}/review`, { approve: false, ...values }, 'Expense rejected')
        }
      />
      <PaymentDialog
        open={dialog === 'pay'}
        onOpenChange={close}
        url={`/expenses/${id}/payments`}
        balance={subtract(expense.amount, expense.paid_total)}
        title="Pay expense"
      />
    </div>
  )
}

interface Category extends Named {
  description: string | null
}
const categoryColumns: Column<Category>[] = [
  { key: 'name', header: 'Name', sortable: true, cell: (r) => <span className="font-medium">{r.name}</span> },
  { key: 'description', header: 'Description', cell: (r) => r.description },
]
const categorySchema = z.object({ name: text(120), description: optionalText() })
const nameOf = (r: Category) => r.name
const Categories = ({ canManage }: { canManage: boolean }) => (
  <ResourceManager<Category, typeof categorySchema>
    url="/expense-categories"
    noun="category"
    nameOf={nameOf}
    columns={categoryColumns}
    schema={categorySchema}
    defaults={(r) => ({ name: r?.name ?? '', description: r?.description ?? '' })}
    fields={[
      { name: 'name', label: 'Name', wide: true },
      { name: 'description', label: 'Description', optional: true, wide: true },
    ]}
    canManage={canManage}
  />
)
