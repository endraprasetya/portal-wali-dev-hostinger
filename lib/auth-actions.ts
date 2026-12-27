'use server'

import { redirect } from 'next/navigation'
import { isStudentId } from '@/lib/student-id'
import { clearSession, createSession } from '@/lib/session'
import { getWaliApiBase } from '@/lib/hostinger-wali-api'

export type LoginState = { error: string } | null

export async function login(_previous: LoginState, formData: FormData): Promise<LoginState> {
  const idSiswa = String(formData.get('id_siswa') ?? '').trim()
  const password = String(formData.get('password') ?? '').trim()

  if (!isStudentId(idSiswa) || !password) {
    return { error: 'ID siswa atau kata sandi tidak sesuai.' }
  }

  try {
    const url = `${getWaliApiBase()}/wali-login.php`
    const res = await fetch(url, {
      method: 'POST',
      cache: 'no-store',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id_siswa: idSiswa, password }),
    })

    const badan = await res.text()
    let mentah: { ok?: boolean; id_siswa?: string; error?: string } | null = null
    try {
      mentah = JSON.parse(badan) as typeof mentah
    } catch {
      const { pesanGagalApiJson } = await import('@/lib/wali-api-parse')
      return { error: pesanGagalApiJson({ status: res.status, url, badan, label: 'wali-login.php' }) }
    }

    if (!res.ok || !mentah?.ok || !mentah.id_siswa) {
      if (res.status === 401) {
        return { error: 'ID siswa atau kata sandi tidak sesuai.' }
      }
      if (mentah?.error) {
        console.error('[wali-login.php]', res.status, mentah.error)
      }
      return { error: 'Tidak dapat terhubung ke server. Silakan coba lagi.' }
    }

    await createSession(String(mentah.id_siswa))
  } catch (error) {
    console.error('Login session failed')
    if (error instanceof Error && error.message === 'NEXT_REDIRECT') throw error
    return { error: 'Sesi login belum bisa dibuat. Silakan coba lagi.' }
  }

  redirect('/')
}

export async function logout() {
  await clearSession()
  redirect('/login')
}