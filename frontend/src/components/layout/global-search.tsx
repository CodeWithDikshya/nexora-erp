import { useQuery } from '@tanstack/react-query'
import { Command } from 'cmdk'
import { Search } from 'lucide-react'
import { Dialog } from 'radix-ui'
import { useDeferredValue, useEffect, useState } from 'react'
import { useNavigate } from 'react-router'
import { api } from '@/lib/api'

interface Result {
  type: string
  title: string
  detail: string | null
  link: string
}

export function GlobalSearch() {
  const [open, setOpen] = useState(false)
  const [text, setText] = useState('')
  const term = useDeferredValue(text.trim())
  const navigate = useNavigate()
  const { data, isFetching } = useQuery({
    queryKey: ['search', term],
    queryFn: async ({ signal }) =>
      (await api.get<{ data: Result[] }>('/search', { params: { q: term }, signal })).data.data,
    enabled: open && term.length >= 2,
  })

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault()
        setOpen((value) => !value)
      }
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [])

  return (
    <Dialog.Root open={open} onOpenChange={setOpen}>
      <Dialog.Trigger
        className="flex h-9 w-9 shrink-0 items-center justify-center gap-2 rounded-md border border-input bg-surface text-muted-foreground hover:bg-muted lg:w-64 lg:justify-start lg:px-3"
        aria-label="Search"
      >
        <Search className="size-4" aria-hidden />
        <span className="hidden flex-1 text-left lg:block">Search</span>
        <kbd className="hidden font-sans text-xs lg:block">Ctrl K</kbd>
      </Dialog.Trigger>
      <Dialog.Portal>
        <Dialog.Overlay className="fixed inset-0 z-50 bg-black/45" />
        <Dialog.Content
          aria-describedby={undefined}
          className="fixed top-[12vh] left-1/2 z-50 w-[calc(100vw-1.5rem)] max-w-xl -translate-x-1/2 rounded-lg border bg-surface"
        >
          <Dialog.Title className="sr-only">Search everything</Dialog.Title>
          <Command shouldFilter={false}>
            <Command.Input
              value={text}
              onValueChange={setText}
              placeholder="Employee, product, customer or document number"
              className="h-12 w-full border-b bg-transparent px-4 text-base outline-none"
            />
            <Command.List className="max-h-[50vh] overflow-y-auto p-1.5">
              {term.length < 2 && (
                <p className="px-3 py-6 text-center text-muted-foreground">Type at least two characters</p>
              )}
              {term.length >= 2 && !isFetching && data?.length === 0 && (
                <p className="px-3 py-6 text-center text-muted-foreground">Nothing found for “{term}”</p>
              )}
              {data?.map((result) => (
                <Command.Item
                  key={result.type + result.link}
                  value={result.type + result.link}
                  className="flex cursor-pointer items-center justify-between gap-4 rounded-md px-3 py-2 data-[selected=true]:bg-muted"
                  onSelect={() => {
                    setOpen(false)
                    setText('')
                    void navigate(result.link)
                  }}
                >
                  <span className="min-w-0 truncate">
                    {result.title}{' '}
                    <span className="text-muted-foreground">{result.detail?.replace(/_/g, ' ')}</span>
                  </span>
                  <span className="shrink-0 text-xs text-muted-foreground">{result.type}</span>
                </Command.Item>
              ))}
            </Command.List>
          </Command>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  )
}
