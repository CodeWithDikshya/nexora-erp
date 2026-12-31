import { Tabs as Radix } from 'radix-ui'
import type { ReactNode } from 'react'
import { useSearchParams } from 'react-router'

interface Tab {
  key: string
  label: string
  content: ReactNode
}

/** Tabs whose choice lives in the address, so a tab can be linked to and survives a reload. */
export function Tabs({ tabs }: { tabs: (Tab | false)[] }) {
  const [params, setParams] = useSearchParams()
  const shown = tabs.filter((tab): tab is Tab => Boolean(tab))
  const current = shown.find((tab) => tab.key === params.get('tab')) ?? shown[0]
  if (!current) return null
  if (shown.length === 1) return current.content

  return (
    <Radix.Root value={current.key} onValueChange={(key) => setParams({ tab: key })}>
      <Radix.List className="mb-5 flex gap-5 overflow-x-auto border-b">
        {shown.map((tab) => (
          <Radix.Trigger
            key={tab.key}
            value={tab.key}
            className="-mb-px border-b-2 border-transparent pb-2.5 text-sm whitespace-nowrap text-muted-foreground hover:text-foreground data-[state=active]:border-primary data-[state=active]:font-medium data-[state=active]:text-foreground"
          >
            {tab.label}
          </Radix.Trigger>
        ))}
      </Radix.List>
      <Radix.Content value={current.key} tabIndex={-1}>
        {current.content}
      </Radix.Content>
    </Radix.Root>
  )
}
