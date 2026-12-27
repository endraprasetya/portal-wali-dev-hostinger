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
    const res = await fetch(`${getWaliApiBase()}/wali-login.php`, {
      method: 'POST',
      cache: 'no-store',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id_siswa: idSiswa, password }),
    })

    const mentah = await res.json().catch(() => null) as { ok?: boolean; id_siswa?: string; error?: string } | null
    if (!res.ok || !mentah?.ok || !mentah.id_siswa) {
      if (res.status === 401) {
        return { error: 'ID siswa atau kata sandi tidak sesuai.' }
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