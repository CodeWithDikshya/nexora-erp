import type { ReactNode } from 'react'
import { useNavigate } from 'react-router'
import { Button } from '@/components/ui/button'
import { toApiError } from '@/lib/api'
import { lineMessage } from './line-editor'

export function FormRow({
  label,
  htmlFor,
  optional,
  error,
  children,
}: {
  label: string
  htmlFor?: string
  optional?: boolean
  error?: string
  children: ReactNode
}) {
  return (
    <div className="space-y-1.5">
      <label htmlFor={htmlFor} className="block font-medium">
        {label}
        {optional && <span className="font-normal text-muted-foreground"> (optional)</span>}
      </label>
      {children}
      {error && (
        <p role="alert" className="text-[13px] text-danger">
          {error}
        </p>
      )}
    </div>
  )
}

export function FormFooter({
  error,
  busy,
  submitLabel,
}: {
  error?: string
  busy: boolean
  submitLabel: string
}) {
  const navigate = useNavigate()
  return (
    <div className="space-y-4">
      {error && (
        <p role="alert" className="rounded-md bg-danger-soft px-3 py-2 text-danger">
          {error}
        </p>
      )}
      <div className="flex justify-end gap-2">
        <Button variant="outline" onClick={() => void navigate(-1)}>
          Cancel
        </Button>
        <Button type="submit" loading={busy}>
          {submitLabel}
        </Button>
      </div>
    </div>
  )
}

/** One readable sentence for a failed document save. */
export function saveError(error: unknown): string {
  const { message, fields } = toApiError(error)
  return lineMessage(fields) ?? message
}
