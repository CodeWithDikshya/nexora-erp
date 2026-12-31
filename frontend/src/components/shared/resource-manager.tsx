import { Pencil, Plus, Trash2 } from 'lucide-react'
import { useMemo, useState } from 'react'
import type { DefaultValues, FieldValues } from 'react-hook-form'
import type * as z from 'zod'
import { Button } from '@/components/ui/button'
import { useAction } from '@/hooks/use-action'
import { Confirm } from './confirm'
import { type Column, DataTable } from './data-table'
import { type Field, FormDialog } from './form'

interface ResourceManagerProps<T extends { id: number }, S extends z.ZodType<FieldValues, FieldValues>> {
  url: string
  /** Singular, lower case: "warehouse". */
  noun: string
  nameOf: (row: T) => string
  columns: Column<T>[]
  schema: S
  fields: Field[]
  /** Values for the form, from the row being edited or null for a new one. */
  defaults: (row: T | null) => DefaultValues<z.input<S>>
  canManage: boolean
  searchLabel?: string
  hint?: string
  onRowClick?: (row: T) => void
}

/** List, add, edit and delete for simple reference data. */
export function ResourceManager<T extends { id: number }, S extends z.ZodType<FieldValues, FieldValues>>({
  url,
  noun,
  nameOf,
  columns,
  schema,
  fields,
  defaults,
  canManage,
  searchLabel,
  hint,
  onRowClick,
}: ResourceManagerProps<T, S>) {
  const { send } = useAction()
  const [editing, setEditing] = useState<T | 'new' | null>(null)
  const [deleting, setDeleting] = useState<T | null>(null)
  const row = editing === 'new' ? null : editing

  const allColumns = useMemo<Column<T>[]>(
    () =>
      canManage
        ? [
            ...columns,
            {
              key: 'actions',
              header: '',
              align: 'right',
              cell: (item) => (
                <span className="inline-flex gap-1" onClick={(e) => e.stopPropagation()}>
                  <Button
                    variant="ghost"
                    size="icon"
                    className="size-7"
                    aria-label={`Edit ${nameOf(item)}`}
                    onClick={() => setEditing(item)}
                  >
                    <Pencil />
                  </Button>
                  <Button
                    variant="ghost"
                    size="icon"
                    className="size-7"
                    aria-label={`Delete ${nameOf(item)}`}
                    onClick={() => setDeleting(item)}
                  >
                    <Trash2 />
                  </Button>
                </span>
              ),
            },
          ]
        : columns,
    [canManage, columns, nameOf],
  )

  return (
    <>
      <DataTable
        url={url}
        columns={allColumns}
        searchLabel={searchLabel}
        onRowClick={onRowClick}
        empty={{ title: `No ${noun} yet`, hint: canManage ? hint : undefined }}
        toolbar={
          canManage && (
            <Button className="ml-auto" size="sm" onClick={() => setEditing('new')}>
              <Plus aria-hidden /> Add {noun}
            </Button>
          )
        }
      />
      <FormDialog
        key={editing === 'new' ? 'new' : (row?.id ?? 'closed')}
        open={editing !== null}
        onOpenChange={(open) => !open && setEditing(null)}
        title={row ? `Edit ${noun}` : `Add ${noun}`}
        schema={schema}
        fields={fields}
        defaults={defaults(row)}
        submitLabel={row ? 'Save changes' : `Add ${noun}`}
        onSubmit={(values) =>
          send(
            row ? 'put' : 'post',
            row ? `${url}/${row.id}` : url,
            values,
            row ? 'Changes saved' : `Added ${noun}`,
          )
        }
      />
      <Confirm
        open={deleting !== null}
        onOpenChange={(open) => !open && setDeleting(null)}
        title={`Delete ${deleting ? nameOf(deleting) : noun}?`}
        confirmLabel={`Delete ${noun}`}
        danger
        onConfirm={() => send('delete', `${url}/${deleting?.id}`, undefined, `Deleted ${noun}`)}
      >
        You can only delete a {noun} that nothing else uses.
      </Confirm>
    </>
  )
}
