import { Command } from 'cmdk'
import { Check, ChevronsUpDown } from 'lucide-react'
import { Popover } from 'radix-ui'
import { useDeferredValue, useState } from 'react'
import { useList } from '@/hooks/use-list'
import { cn } from '@/lib/utils'

export interface EntityOption {
  id: number
  name?: string
  full_name?: string
  sku?: string
  employee_code?: string
}

interface EntitySelectProps<T extends EntityOption> {
  id?: string
  url: string
  params?: Record<string, string>
  value: number | null | undefined
  /** Shown before the list has loaded, when editing an existing record. */
  valueLabel?: string
  onChange: (id: number | null, option: T | null) => void
  placeholder?: string
  clearable?: boolean
  invalid?: boolean
  'aria-label'?: string
}

const optionLabel = (option: EntityOption) => option.full_name ?? option.name ?? ''

/** Picks a related record, searching on the server so it works with thousands of rows. */
export function EntitySelect<T extends EntityOption>({
  id,
  url,
  params,
  value,
  valueLabel,
  onChange,
  placeholder = 'Choose',
  clearable,
  invalid,
  ...rest
}: EntitySelectProps<T>) {
  const [open, setOpen] = useState(false)
  const [text, setText] = useState('')
  const [picked, setPicked] = useState<T | null>(null)
  const search = useDeferredValue(text)
  const query = useList<T>(
    url,
    { ...params, per_page: '20', ...(search ? { search } : {}) },
    open || (value != null && !picked && !valueLabel),
  )
  const options = query.data?.data ?? []
  const current = picked?.id === value ? picked : options.find((option) => option.id === value)
  const shown = value == null ? '' : current ? optionLabel(current) : (valueLabel ?? '')

  const choose = (option: T | null) => {
    setPicked(option)
    onChange(option?.id ?? null, option)
    setOpen(false)
    setText('')
  }

  return (
    <Popover.Root open={open} onOpenChange={setOpen}>
      <Popover.Trigger
        id={id}
        type="button"
        role="combobox"
        aria-expanded={open}
        aria-invalid={invalid || undefined}
        aria-label={rest['aria-label'] ? `${rest['aria-label']}${shown ? `: ${shown}` : ''}` : undefined}
        className="flex h-9 w-full items-center justify-between gap-2 rounded-md border border-input bg-surface px-3 text-left text-sm aria-invalid:border-danger"
      >
        <span className={cn('truncate', !shown && 'text-muted-foreground')}>{shown || placeholder}</span>
        <ChevronsUpDown className="size-4 shrink-0 text-muted-foreground" aria-hidden />
      </Popover.Trigger>
      <Popover.Content
        align="start"
        sideOffset={4}
        className="z-50 w-(--radix-popover-trigger-width) min-w-64 rounded-md border bg-surface shadow-lg shadow-black/10"
      >
        <Command shouldFilter={false}>
          <Command.Input
            value={text}
            onValueChange={setText}
            placeholder="Search"
            className="h-9 w-full border-b bg-transparent px-3 text-sm outline-none"
          />
          <Command.List className="max-h-60 overflow-y-auto p-1">
            {query.isError && <p className="px-2.5 py-3 text-danger">The list could not be loaded.</p>}
            {!query.isFetching && !query.isError && options.length === 0 && (
              <p className="px-2.5 py-3 text-muted-foreground">Nothing found</p>
            )}
            {clearable && value != null && (
              <Command.Item
                value="__clear"
                onSelect={() => choose(null)}
                className="cursor-pointer rounded px-2.5 py-1.5 text-muted-foreground data-[selected=true]:bg-muted"
              >
                Clear choice
              </Command.Item>
            )}
            {options.map((option) => (
              <Command.Item
                key={option.id}
                value={String(option.id)}
                onSelect={() => choose(option)}
                className="flex cursor-pointer items-center justify-between gap-3 rounded px-2.5 py-1.5 data-[selected=true]:bg-muted"
              >
                <span className="truncate">{optionLabel(option)}</span>
                <span className="flex shrink-0 items-center gap-2 text-xs text-muted-foreground">
                  {option.sku ?? option.employee_code}
                  {option.id === value && <Check className="size-4 text-primary" aria-label="Chosen" />}
                </span>
              </Command.Item>
            ))}
          </Command.List>
        </Command>
      </Popover.Content>
    </Popover.Root>
  )
}
