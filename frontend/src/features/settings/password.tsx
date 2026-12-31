import { useNavigate } from 'react-router'
import { toast } from 'sonner'
import * as z from 'zod'
import { SchemaForm } from '@/components/shared/form'
import { PageHeader, Panel } from '@/components/shared/page'
import { api } from '@/lib/api'
import { password } from '@/utils/schema'

const schema = z
  .object({ current_password: z.string().min(1, 'Required'), password, password_confirmation: z.string() })
  .refine((v) => v.password === v.password_confirmation, {
    path: ['password_confirmation'],
    message: 'The passwords do not match',
  })

export function PasswordPage() {
  const navigate = useNavigate()
  return (
    <>
      <PageHeader title="Change password" />
      <Panel className="max-w-md">
        <SchemaForm
          schema={schema}
          defaults={{ current_password: '', password: '', password_confirmation: '' }}
          fields={[
            { name: 'current_password', label: 'Current password', type: 'password', wide: true },
            {
              name: 'password',
              label: 'New password',
              type: 'password',
              wide: true,
              hint: 'At least 10 characters, with a letter and a number.',
            },
            { name: 'password_confirmation', label: 'New password again', type: 'password', wide: true },
          ]}
          submitLabel="Change password"
          onSubmit={async (values) => {
            await api.put('/auth/password', values)
            toast.success('Password changed')
            await navigate('/')
          }}
        />
      </Panel>
    </>
  )
}
