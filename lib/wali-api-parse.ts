/** Bantu debugging ketika PHP mengembalikan HTML (404 Node) bukan JSON. */
export function ringkasBadanApi(teks: string, max = 120): string {
  return teks.replace(/\s+/g, ' ').trim().slice(0, max)
}

export function teksSepertiHtml(teks: string): boolean {
  const trim = teks.trimStart().toLowerCase()
  return trim.startsWith('<') || trim.startsWith('<!doctype')
}

export function pesanGagalApiJson(opts: {
  status: number
  url: string
  badan: string
  label: string
}): string {
  const { status, url, badan, label } = opts
  if (teksSepertiHtml(badan) || status === 404) {
    console.error(`[${label}] respons HTML/non-JSON`, { status, url, cuplikan: ringkasBadanApi(badan) })
    return `Endpoint ${label} tidak terjangkau (${status}). Set WALI_API_BASE ke API PHP dev-guru (bukan domain Node portal-wali-dev).`
  }
  console.error(`[${label}] JSON tidak valid`, { status, url, cuplikan: ringkasBadanApi(badan) })
  return 'Tidak dapat terhubung ke server. Silakan coba lagi.'
}