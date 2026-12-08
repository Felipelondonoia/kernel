export type Theme = 'light' | 'dark'

export function getInitialTheme(): Theme {
  try {
    const stored = localStorage.getItem('sige.theme')
    if (stored === 'light' || stored === 'dark') return stored
  } catch {
    /* almacenamiento no disponible */
  }
  return window.matchMedia?.('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'
}

export function applyTheme(theme: Theme) {
  document.documentElement.classList.toggle('dark', theme === 'dark')
  try {
    localStorage.setItem('sige.theme', theme)
  } catch {
    /* sin persistencia */
  }
}
