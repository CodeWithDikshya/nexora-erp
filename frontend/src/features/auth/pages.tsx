import { useQueryClient } from '@tanstack/react-query'
import { type ReactNode, useState } from 'react'
import { Link, Navigate, useLocation, useNavigate, useSearchParams } from 'react-router'
import * as z from 'zod'
import { SchemaForm } from '@/components/shared/form'
import { sessionQuery, useMe } from '@/hooks/use-session'
import { api, csrf } from '@/lib/api'
import { password } from '@/utils/schema'

function AuthLayout({ title, children }: { title: string; children: ReactNode }) {
  return (
    <div className="grid min-h-dvh lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
      <div className="hidden flex-col justify-between bg-sidebar p-10 text-sidebar-foreground lg:flex">
        <div className="flex items-center gap-2.5 text-[15px] font-semibold text-white">
          <img src="/icon.svg" alt="" className="size-7 rounded-md ring-1 ring-white/15" /> Nexora
        </div>
        <p className="max-w-md text-3xl leading-snug font-medium text-balance text-white">
          People, stock, sales and money, kept in one set of books.
        </p>
        <p className="max-w-sm">
          Every payslip, stock movement and payment can be traced to who did it and when.
        </p>
      </div>
      <main className="flex items-center justify-center bg-surface px-5 py-10">
        <div className="w-full max-w-sm">
          <h1 className="mb-6 text-xl font-semibold tracking-tight">{title}</h1>
          {children}
        </div>
      </main>
    </div>
  )
}

const loginSchema = z.object({
  email: z.email('Enter your email'),
  password: z.string().min(1, 'Enter your password'),
  remember: z.boolean(),
})

export function LoginPage() {
  const { data } = useMe()
  const client = useQueryClient()
  const navigate = useNavigate()
  const from = (useLocation().state as { from?: string } | null)?.from ?? '/'
  if (data) return <Navigate to={from} replace />

  return (
    <AuthLayout title="Sign in">
      <SchemaForm
        schema={loginSchema}
        defaults={{ email: '', password: '', remember: false }}
        fields={[
          { name: 'email', label: 'Email', type: 'email', wide: true },
          { name: 'password', label: 'Password', type: 'password', wide: true },
          { name: 'remember', label: 'Keep me signed in', type: 'checkbox', wide: true },
        ]}
        submitLabel="Sign in"
        onSubmit={async (values) => {
          await csrf()
          await api.post('/auth/login', values)
          await client.fetchQuery({ ...sessionQuery, staleTime: 0 })
          await navigate(from, { replace: true })
        }}
      />
      <p className="mt-6">
        <Link to="/forgot-password" className="text-primary underline-offset-4 hover:underline">
          Forgot your password?
        </Link>
      </p>
    </AuthLayout>
  )
}

const BackToSignIn = () => (
  <p className="mt-6">
    <Link to="/login" className="text-primary underline-offset-4 hover:underline">
      Back to sign in
    </Link>
  </p>
)

export function ForgotPasswordPage() {
  const [sent, setSent] = useState(false)
  return (
    <AuthLayout title="Reset your password">
      {sent ? (
        <p role="status">
          If that address has an account, a reset link is on its way. It works for one hour.
        </p>
      ) : (
        <SchemaForm
          schema={z.object({ email: z.email('Enter your email') })}
          defaults={{ email: '' }}
          fields={[{ name: 'email', label: 'Email', type: 'email', wide: true }]}
          submitLabel="Send reset link"
          onSubmit={async (values) => {
            await csrf()
            await api.post('/auth/forgot-password', values)
            setSent(true)
          }}
        />
      )}
      <BackToSignIn />
    </AuthLayout>
  )
}

const resetSchema = z
  .object({ password, password_confirmation: z.string() })
  .refine((v) => v.password === v.password_confirmation, {
    path: ['password_confirmation'],
    message: 'The passwords do not match',
  })

export function ResetPasswordPage() {
  const [params] = useSearchParams()
  const [done, setDone] = useState(false)
  return (
    <AuthLayout title="Choose a new password">
      {done ? (
        <p role="status">Password changed. You can sign in now.</p>
      ) : (
        <SchemaForm
          schema={resetSchema}
          defaults={{ password: '', password_confirmation: '' }}
          fields={[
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
            await csrf()
            await api.post('/auth/reset-password', {
              ...values,
              token: params.get('token'),
              email: params.get('email'),
            })
            setDone(true)
          }}
        />
      )}
      <BackToSignIn />
    </AuthLayout>
  )
}
