/** Browser storage that never throws, for small per-browser preferences. */
export const storage = {
  get(key: string): string | null {
    try {
      return localStorage.getItem(`nexora.${key}`)
    } catch {
      return null
    }
  },
  set(key: string, value: string | null) {
    try {
      if (value === null) localStorage.removeItem(`nexora.${key}`)
      else localStorage.setItem(`nexora.${key}`, value)
    } catch {
      // Private mode or blocked storage: the preference just lasts for this visit.
    }
  },
}
