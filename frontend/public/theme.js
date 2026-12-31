// Runs before the first paint so a dark-theme user never sees a white flash.
try {
  var saved = localStorage.getItem('nexora.theme')
  var dark = saved ? saved === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches
  document.documentElement.classList.toggle('dark', dark)
} catch (e) {
  /* storage is blocked: keep the light theme */
}
