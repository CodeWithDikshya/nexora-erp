import { Plus, Trash2 } from 'lucide-react'
import * as z from 'zod'
import type { Column } from '@/components/shared/data-table'
import { ResourceManager } from '@/components/shared/resource-manager'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useSession } from '@/hooks/use-session'
import { date, money } from '@/utils/format'
import { amount, isoDate, percent, text } from '@/utils/schema'

interface Bracket {
  up_to: string | null
  rate: string
}
interface RuleSet {
  id: number
  name: string
  effective_from: string
  overtime_multiplier: string
  deduct_absence: boolean
  tax_brackets: Bracket[]
}

const columns: Column<RuleSet>[] = [
  { key: 'name', header: 'Rules', cell: (r) => <span className="font-medium">{r.name}</span> },
  { key: 'effective_from', header: 'In force from', sortable: true, cell: (r) => date(r.effective_from) },
  {
    key: 'brackets',
    header: 'Yearly income tax',
    secondary: true,
    cell: (r) =>
      r.tax_brackets
        .map((b) => (b.up_to ? `${b.rate}% to ${money(b.up_to).replace('.00', '')}` : `${b.rate}% above`))
        .join(', '),
  },
  {
    key: 'overtime',
    header: 'Overtime',
    align: 'right',
    secondary: true,
    cell: (r) => `×${r.overtime_multiplier}`,
  },
  {
    key: 'absence',
    header: 'Absence',
    secondary: true,
    cell: (r) => (r.deduct_absence ? 'Unpaid' : 'Ignored'),
  },
]

const schema = z.object({
  name: text(120),
  effective_from: isoDate,
  overtime_multiplier: z.string().regex(/^[0-5](\.\d{1,2})?$/, 'Enter a number from 0 to 5'),
  deduct_absence: z.boolean(),
  tax_brackets: z
    .array(z.object({ up_to: z.union([amount, z.null()]), rate: percent }), {
      error: 'Complete every bracket',
    })
    .superRefine((brackets, ctx) => {
      brackets.forEach((b, i) => {
        const before = brackets[i - 1]?.up_to
        if (b.up_to && before && Number(b.up_to) <= Number(before))
          ctx.addIssue({ code: 'custom', message: 'Each bracket must end above the one before it' })
      })
    }),
})
const nameOf = (r: RuleSet) => r.name

export function PayrollRules() {
  const { can } = useSession()
  return (
    <ResourceManager<RuleSet, typeof schema>
      url="/payroll-rules"
      noun="rule set"
      nameOf={nameOf}
      columns={columns}
      schema={schema}
      defaults={(r) => ({
        name: r?.name ?? '',
        effective_from: r?.effective_from ?? '',
        overtime_multiplier: r?.overtime_multiplier ?? '1.5',
        deduct_absence: r?.deduct_absence ?? true,
        tax_brackets: r?.tax_brackets.map((b) => ({ ...b, rate: String(b.rate) })) ?? [
          { up_to: null, rate: '0' },
        ],
      })}
      fields={[
        { name: 'name', label: 'Name' },
        { name: 'effective_from', label: 'In force from', type: 'date' },
        { name: 'overtime_multiplier', label: 'Overtime pay multiplier', type: 'decimal' },
        { name: 'deduct_absence', label: 'Days with no attendance or leave are unpaid', type: 'checkbox' },
        {
          name: 'tax_brackets',
          label: 'Income tax on yearly taxable pay',
          type: 'custom',
          render: (value, onChange, error) => (
            <Brackets value={value as Bracket[]} onChange={onChange} invalid={Boolean(error)} />
          ),
        },
      ]}
      hint="Add the tax brackets your accountant gives you."
      canManage={can('payroll.prepare')}
    />
  )
}

function Brackets({
  value,
  onChange,
  invalid,
}: {
  value: Bracket[]
  onChange: (value: Bracket[]) => void
  invalid: boolean
}) {
  const change = (index: number, patch: Partial<Bracket>) =>
    onChange(value.map((b, i) => (i === index ? { ...b, ...patch } : b)))
  return (
    <div className="space-y-2">
      {value.map((bracket, index) => (
        <div key={index} className="flex items-center gap-2">
          {bracket.up_to === null ? (
            <span className="flex-1 px-3">{value.length > 1 ? 'Everything above that' : 'All income'}</span>
          ) : (
            <Input
              className="flex-1"
              inputMode="decimal"
              placeholder="Up to"
              aria-label={`Bracket ${index + 1} upper limit`}
              aria-invalid={invalid || undefined}
              value={bracket.up_to}
              onChange={(e) => change(index, { up_to: e.target.value })}
            />
          )}
          <Input
            className="w-24 text-right"
            inputMode="decimal"
            aria-label={`Bracket ${index + 1} rate in percent`}
            value={bracket.rate}
            onChange={(e) => change(index, { rate: e.target.value })}
          />
          <span aria-hidden>%</span>
          <Button
            variant="ghost"
            size="icon"
            aria-label={`Remove bracket ${index + 1}`}
            disabled={bracket.up_to === null}
            onClick={() => onChange(value.filter((_, i) => i !== index))}
          >
            <Trash2 />
          </Button>
        </div>
      ))}
      <Button
        variant="outline"
        size="sm"
        onClick={() => onChange([...value.slice(0, -1), { up_to: '', rate: '' }, value.at(-1)!])}
      >
        <Plus aria-hidden /> Add bracket
      </Button>
    </div>
  )
}
