import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { AxiosError, AxiosHeaders } from 'axios'
import * as z from 'zod'
import { SchemaForm } from './form'

const schema = z.object({ name: z.string().min(1, 'Required'), code: z.string() })
const fields = [
  { name: 'name', label: 'Name' },
  { name: 'code', label: 'Code' },
]

function rejected(status: number, data: unknown) {
  const config = { headers: new AxiosHeaders() }
  return new AxiosError('failed', undefined, config, null, {
    status,
    data,
    statusText: '',
    headers: {},
    config,
  })
}

function show(onSubmit: (values: unknown) => Promise<unknown>) {
  render(
    <QueryClientProvider client={new QueryClient()}>
      <SchemaForm
        schema={schema}
        fields={fields}
        defaults={{ name: '', code: '' }}
        submitLabel="Save"
        onSubmit={onSubmit}
      />
    </QueryClientProvider>,
  )
}

describe('SchemaForm', () => {
  it('stops an invalid form and ties the message to its field', async () => {
    const submit = vi.fn().mockResolvedValue(null)
    show(submit)
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    expect(await screen.findByText('Required')).toBeInTheDocument()
    expect(screen.getByLabelText('Name')).toHaveAccessibleDescription('Required')
    expect(submit).not.toHaveBeenCalled()
  })

  it('puts a message from the server on the field it is about', async () => {
    show(() =>
      Promise.reject(rejected(422, { message: 'Invalid', errors: { code: ['This code is taken.'] } })),
    )
    await userEvent.type(screen.getByLabelText('Name'), 'Main')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    expect(await screen.findByText('This code is taken.')).toBeInTheDocument()
    expect(screen.getByLabelText('Code')).toBeInvalid()
  })

  it('shows a business rule message above the button', async () => {
    show(() => Promise.reject(rejected(409, { message: 'Not enough stock.' })))
    await userEvent.type(screen.getByLabelText('Name'), 'Main')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('Not enough stock.')
  })
})
