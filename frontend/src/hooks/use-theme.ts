import { useCallback, useState } from 'react'
import { storage } from '@/lib/storage'

export function useTheme() {
  const [dark, setDark] = useState(() => document.documentElement.classList.contains('dark'))
  const toggle = useCallback(() => {
    const next = !document.documentElement.classList.contains('dark')
    document.documentElement.classList.toggle('dark', next)
    storage.set('theme', next ? 'dark' : 'light')
    setDark(next)
  }, [])
  return { dark, toggle }
}
