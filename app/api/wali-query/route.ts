import { cookies } from 'next/headers'
import { getWaliApiBase } from '@/lib/hostinger-wali-api'
import { SESSION_COOKIE } from '@/lib/session-token'

export async function POST(request: Request) {
  const body = await request.text()
  const cookieStore = await cookies()
  const sesi = cookieStore.get(SESSION_COOKIE)?.value?.trim() ?? ''

  const res = await fetch(`${getWaliApiBase()}/wali-query.php`, {
    method: 'POST',
    cache: 'no-store',
    headers: {
      'Content-Type': 'application/json',
      ...(sesi ? { 'X-Wali-Session': sesi } : {}),
    },
    body,
  })

  const teks = await res.text()
  const jenis = res.headers.get('content-type') ?? 'application/json; charset=utf-8'
  return new Response(teks, { status: res.status, headers: { 'Content-Type': jenis } })
}