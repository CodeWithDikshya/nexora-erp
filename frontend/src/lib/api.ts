import axios, { AxiosError } from 'axios'
import { storage } from './storage'

const origin: string = import.meta.env.VITE_API_URL ?? ''

let organizationId: string | null = storage.get('organization')

/** The server checks that the user belongs to this organization before using it. */
export function setOrganization(id: number | null) {
  organizationId = id === null ? null : String(id)
  storage.set('organization', organizationId)
}

export const api = axios.create({
  baseURL: `${origin}/api/v1`,
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json' },
})

api.interceptors.request.use((config) => {
  if (organizationId) config.headers.set('X-Organization-Id', organizationId)
  return config
})

/** Laravel answers 419 when the CSRF cookie has expired. Fetch a new one and try once more. */
api.interceptors.response.use(undefined, async (error: AxiosError) => {
  const config = error.config as (typeof error.config & { retried?: boolean }) | undefined
  if (error.response?.status === 419 && config && !config.retried) {
    config.retried = true
    await csrf()
    return api.request(config)
  }
  throw error
})

export const csrf = () => axios.get(`${origin}/sanctum/csrf-cookie`, { withCredentials: true })

interface ErrorBody {
  message?: string
  code?: string
  errors?: Record<string, string[]>
}

export interface ApiError {
  status: number | null
  message: string
  fields: Record<string, string>
}

export function toApiError(error: unknown): ApiError {
  if (!axios.isAxiosError<ErrorBody>(error))
    return { status: null, message: 'Something went wrong. Try again.', fields: {} }
  const { response } = error
  if (!response)
    return {
      status: null,
      message: 'Cannot reach the server. Check your connection and try again.',
      fields: {},
    }
  const fields = Object.fromEntries(
    Object.entries(response.data?.errors ?? {}).map(([key, messages]) => [key, messages[0] ?? '']),
  )
  const fallback: Record<number, string> = {
    401: 'Your session has ended. Sign in again.',
    403: 'You do not have permission to do this.',
    404: 'This record does not exist, or you cannot see it.',
    429: 'Too many attempts. Wait a minute and try again.',
  }
  const known =
    response.status < 500 &&
    response.data?.message &&
    response.data.message !== 'This action is unauthorized.'
  return {
    status: response.status,
    message: known
      ? response.data.message!
      : (fallback[response.status] ?? 'The server had a problem. Try again in a moment.'),
    fields,
  }
}

/** Download through the API client, so the session and organization headers go along. */
export async function download(url: string, params?: Record<string, string>) {
  const response = await api.get<Blob>(url, { responseType: 'blob', params })
  const disposition = String(response.headers['content-disposition'] ?? '')
  const name =
    /filename\*=(?:utf-8'')?([^;]+)/i.exec(disposition)?.[1] ??
    /filename="?([^";]+)"?/i.exec(disposition)?.[1] ??
    'download'
  const href = URL.createObjectURL(response.data)
  const link = document.createElement('a')
  link.href = href
  link.download = decodeURIComponent(name)
  link.click()
  setTimeout(() => URL.revokeObjectURL(href), 1000)
}
