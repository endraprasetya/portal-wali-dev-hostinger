/** Basis URL API PHP (tanpa slash akhir). */
export function getWaliApiBase(): string {
  const mentah = (
    process.env.WALI_API_BASE ||
    process.env.NEXT_PUBLIC_WALI_API_BASE ||
    'https://dev-guru.sdipalmadinahnogosari.sch.id/api'
  ).trim()
  return mentah.replace(/\/$/, '')
}