import 'server-only'

import { cookies } from 'next/headers'
import { getWaliApiBase } from '@/lib/hostinger-wali-api'

/**
 * Klien data server Portal Wali → MySQL Hostinger lewat `POST …/wali-query.php`.
 * Auth: cookie `wali_session` (HMAC) diteruskan sebagai header `X-Wali-Session`.
 */

type GalatData = { message: string; code?: string; details?: string; hint?: string }
type BarisDb = Record<string, any>
type HasilBanyak = { data: BarisDb[] | null; error: GalatData | null; count?: number | null }
type HasilSatu = { data: BarisDb | null; error: GalatData | null; count?: number | null }
type HasilData = HasilBanyak | HasilSatu

type Op =
  | '='
  | '!='
  | '>'
  | '<'
  | '>='
  | '<='
  | 'ilike'
  | 'like'
  | 'in'
  | 'is'
  | 'not'

type Filter =
  | [string, Op, unknown]
  | { op: 'or'; parts: [string, string, unknown][] }

type Order = { col: string; asc: boolean }

type ModeBaris = 'banyak' | 'satu' | 'mungkin'

const BATAS_MS = 30_000
const BATAS_BARIS = 5000
/** Maks. fetch paralel ke wali-query.php (sisanya antre FIFO). */
const BATAS_KONKURENSI_WALI = 5

let antrianAktif = 0
const antrianTunggu: Array<() => void> = []

function pompaAntreanWali() {
  while (antrianAktif < BATAS_KONKURENSI_WALI && antrianTunggu.length > 0) {
    const jalankan = antrianTunggu.shift()!
    jalankan()
  }
}

function antreanPermintaanWali<T>(kerja: () => Promise<T>): Promise<T> {
  return new Promise((resolve, reject) => {
    const jalankan = () => {
      antrianAktif++
      kerja()
        .then(resolve, reject)
        .finally(() => {
          antrianAktif--
          pompaAntreanWali()
        })
    }
    antrianTunggu.push(jalankan)
    pompaAntreanWali()
  })
}

function dasarApi() {
  return getWaliApiBase()
}

function galat(message: string, code?: string): GalatData {
  return code ? { message, code } : { message }
}

function kosong(data: any, message: string, code?: string): HasilData {
  return { data, error: galat(message, code), count: null }
}

async function kirimDenganSesi(
  body: Record<string, unknown>,
  sesi: string,
): Promise<{
  json: Record<string, unknown> | null
  status: number
  pesan: string | null
}> {
  const kontrol = new AbortController()
  const timer = setTimeout(() => kontrol.abort(), BATAS_MS)
  try {
    const res = await fetch(`${dasarApi()}/wali-query.php`, {
      method: 'POST',
      cache: 'no-store',
      signal: kontrol.signal,
      headers: {
        'Content-Type': 'application/json',
        ...(sesi ? { 'X-Wali-Session': sesi } : {}),
      },
      body: JSON.stringify(body),
    })
    const teks = (await res.text()).trim()
    if (!teks) {
      return { json: null, status: res.status, pesan: res.ok ? null : 'Respons database kosong.' }
    }
    if (teks.startsWith('<')) {
      return {
        json: null,
        status: res.status,
        pesan: 'Server mengembalikan HTML, bukan JSON. Periksa wali-query.php di Hostinger.',
      }
    }
    let json: Record<string, unknown>
    try {
      json = JSON.parse(teks) as Record<string, unknown>
    } catch {
      return { json: null, status: res.status, pesan: 'Respons database tidak valid.' }
    }
    const pesan = String(json.error ?? json.pesan ?? '').trim()
    if (!res.ok || pesan) {
      return { json, status: res.status, pesan: pesan || `Permintaan ditolak (${res.status}).` }
    }
    return { json, status: res.status, pesan: null }
  } catch (error) {
    const batal = error instanceof Error && error.name === 'AbortError'
    return {
      json: null,
      status: 0,
      pesan: batal
        ? 'Database Hostinger tidak menjawab tepat waktu. Coba lagi; bagian lain aplikasi tetap bisa dipakai.'
        : 'Koneksi ke database Hostinger gagal.',
    }
  } finally {
    clearTimeout(timer)
  }
}

async function kirim(body: Record<string, unknown>): Promise<{
  json: Record<string, unknown> | null
  status: number
  pesan: string | null
}> {
  const cookieStore = await cookies()
  const sesi = cookieStore.get('wali_session')?.value?.trim() ?? ''
  return antreanPermintaanWali(() => kirimDenganSesi(body, sesi))
}

function sesuaikanPesan(pesan: string, tabel: string) {
  const kolom = pesan.match(/Unknown column '([^']+)'/i)?.[1]
  if (kolom) return `column ${tabel}.${kolom} does not exist`
  return pesan
}

type PendengarPg = { table: string; cb: () => void }
type PendengarSiar = { channel: string; event: string; cb: (pesan: { payload?: unknown }) => void }

const pendengarPg: PendengarPg[] = []
const pendengarSiar: PendengarSiar[] = []

function siarkanPerubahan(tabel: string) {
  for (const item of pendengarPg) {
    if (item.table === tabel) item.cb()
  }
  if (typeof window === 'undefined' || typeof BroadcastChannel === 'undefined') return
  try {
    const kanal = new BroadcastChannel('portal-mysql')
    kanal.postMessage({ jenis: 'pg', tabel })
    kanal.close()
  } catch {
    /* saluran antar-tab tidak tersedia */
  }
}

function siarkanAcara(channel: string, event: string, payload: unknown) {
  const pesan = { payload }
  for (const item of pendengarSiar) {
    if (item.channel === channel && item.event === event) item.cb(pesan)
  }
  if (typeof window === 'undefined' || typeof BroadcastChannel === 'undefined') return
  try {
    const kanal = new BroadcastChannel('portal-mysql')
    kanal.postMessage({ jenis: 'broadcast', channel, event, payload })
    kanal.close()
  } catch {
    /* abaikan */
  }
}

if (typeof window !== 'undefined' && typeof BroadcastChannel !== 'undefined') {
  try {
    const induk = new BroadcastChannel('portal-mysql')
    induk.addEventListener('message', (event) => {
      const data = event.data as { jenis?: string; tabel?: string; channel?: string; event?: string; payload?: unknown }
      if (data?.jenis === 'pg' && data.tabel) {
        for (const item of pendengarPg) {
          if (item.table === data.tabel) item.cb()
        }
      }
      if (data?.jenis === 'broadcast' && data.channel && data.event) {
        const pesan = { payload: data.payload }
        for (const item of pendengarSiar) {
          if (item.channel === data.channel && item.event === data.event) item.cb(pesan)
        }
      }
    })
  } catch {
    /* abaikan */
  }
}

class KanalLokal {
  private hidup = true
  private pg: PendengarPg | null = null
  private siar: PendengarSiar | null = null

  constructor(private nama: string) {}

  on(
    jenis: string,
    filter: { event?: string; table?: string; schema?: string; filter?: string },
    cb: (pesan?: any) => void,
  ) {
    if (!this.hidup) return this
    if (jenis === 'postgres_changes' && filter.table) {
      const tabel = filter.table
      this.pg = { table: tabel, cb: () => cb() }
      pendengarPg.push(this.pg)
    }
    if (jenis === 'broadcast' && filter.event) {
      this.siar = { channel: this.nama, event: filter.event, cb: (pesan) => cb(pesan) }
      pendengarSiar.push(this.siar)
    }
    return this
  }

  subscribe(cb?: (status: string) => void) {
    queueMicrotask(() => {
      if (this.hidup) cb?.('SUBSCRIBED')
    })
    return this
  }

  send(pesan: { type?: string; event?: string; payload?: unknown }) {
    if (pesan.event) siarkanAcara(this.nama, pesan.event, pesan.payload)
    return Promise.resolve('ok' as const)
  }

  lepas() {
    this.hidup = false
    if (this.pg) {
      const idx = pendengarPg.indexOf(this.pg)
      if (idx >= 0) pendengarPg.splice(idx, 1)
    }
    if (this.siar) {
      const idx = pendengarSiar.indexOf(this.siar)
      if (idx >= 0) pendengarSiar.splice(idx, 1)
    }
  }
}

class PembangunKueri implements PromiseLike<HasilBanyak> {
  private kolom = '*'
  private filters: Filter[] = []
  private orders: Order[] = []
  private limitVal = BATAS_BARIS
  private offsetVal = 0
  private aksi: 'select' | 'insert' | 'update' | 'delete' | 'upsert' = 'select'
  private nilai: unknown = null
  private mode: ModeBaris = 'banyak'
  private hanyaHitung = false
  private konflik: string | null = null
  private dijalankan: Promise<HasilData> | null = null

  constructor(private tabel: string) {}

  select(kolom = '*', opsi?: { count?: string; head?: boolean }) {
    this.kolom = kolom || '*'
    if (opsi?.head) this.hanyaHitung = true
    if (this.aksi === 'select') this.aksi = 'select'
    return this
  }

  insert(nilai: unknown) {
    this.aksi = 'insert'
    this.nilai = nilai
    return this
  }

  update(nilai: Record<string, unknown>) {
    this.aksi = 'update'
    this.nilai = nilai
    return this
  }

  upsert(nilai: unknown, opsi?: { onConflict?: string }) {
    this.aksi = 'upsert'
    this.nilai = nilai
    this.konflik = opsi?.onConflict || null
    return this
  }

  delete() {
    this.aksi = 'delete'
    return this
  }

  eq(kolom: string, nilai: unknown) {
    this.filters.push([kolom, '=', nilai])
    return this
  }

  neq(kolom: string, nilai: unknown) {
    this.filters.push([kolom, '!=', nilai])
    return this
  }

  gt(kolom: string, nilai: unknown) {
    this.filters.push([kolom, '>', nilai])
    return this
  }

  gte(kolom: string, nilai: unknown) {
    this.filters.push([kolom, '>=', nilai])
    return this
  }

  lt(kolom: string, nilai: unknown) {
    this.filters.push([kolom, '<', nilai])
    return this
  }

  lte(kolom: string, nilai: unknown) {
    this.filters.push([kolom, '<=', nilai])
    return this
  }

  like(kolom: string, nilai: unknown) {
    this.filters.push([kolom, 'like', nilai])
    return this
  }

  ilike(kolom: string, nilai: unknown) {
    this.filters.push([kolom, 'ilike', nilai])
    return this
  }

  is(kolom: string, nilai: unknown) {
    this.filters.push([kolom, 'is', nilai])
    return this
  }

  in(kolom: string, nilai: unknown[]) {
    this.filters.push([kolom, 'in', nilai ?? []])
    return this
  }

  not(kolom: string, operator: string, nilai: unknown) {
    this.filters.push([kolom, 'not', [operator, nilai]])
    return this
  }

  or(klausa: string) {
    const parts = pecahOr(klausa)
      .map((bagian) => {
        const cocok = bagian.match(/^([A-Za-z0-9_]+)\.(eq|neq|ilike|like|gt|gte|lt|lte|is)\.(.*)$/i)
        if (!cocok) return null
        let nilai: unknown = cocok[3]
        if (typeof nilai === 'string' && nilai.startsWith('"') && nilai.endsWith('"')) {
          nilai = nilai.slice(1, -1)
        }
        if (nilai === 'null') nilai = null
        return [cocok[1], cocok[2].toLowerCase(), nilai] as [string, string, unknown]
      })
      .filter((item): item is [string, string, unknown] => Boolean(item))
    if (parts.length) this.filters.push({ op: 'or', parts })
    return this
  }

  order(kolom: string, _opsi?: { ascending?: boolean; nullsFirst?: boolean }) {
    this.orders.push({ col: kolom, asc: _opsi?.ascending !== false })
    return this
  }

  limit(n: number) {
    this.limitVal = n
    return this
  }

  range(from: number, to: number) {
    this.offsetVal = Math.max(0, from)
    this.limitVal = Math.max(0, to - from + 1)
    return this
  }

  single() {
    this.mode = 'satu'
    return this.sebagaiSatu()
  }

  maybeSingle() {
    this.mode = 'mungkin'
    return this.sebagaiSatu()
  }

  private sebagaiSatu(): PromiseLike<HasilSatu> {
    const diri = this
    return {
      then<TResult1 = HasilSatu, TResult2 = never>(
        onfulfilled?: ((value: HasilSatu) => TResult1 | PromiseLike<TResult1>) | null,
        onrejected?: ((reason: any) => TResult2 | PromiseLike<TResult2>) | null,
      ): PromiseLike<TResult1 | TResult2> {
        return diri.jalankan().then((hasil) => {
          if (!onfulfilled) return hasil as HasilSatu as TResult1
          return onfulfilled(hasil as HasilSatu)
        }, onrejected)
      },
    }
  }

  then<TResult1 = HasilBanyak, TResult2 = never>(
    onfulfilled?: ((value: HasilBanyak) => TResult1 | PromiseLike<TResult1>) | null,
    onrejected?: ((reason: any) => TResult2 | PromiseLike<TResult2>) | null,
  ): Promise<TResult1 | TResult2> {
    return this.jalankan().then((hasil) => {
      if (!onfulfilled) return hasil as HasilBanyak as TResult1
      return onfulfilled(hasil as HasilBanyak)
    }, onrejected)
  }

  private jalankan() {
    if (!this.dijalankan) this.dijalankan = this.eksekusi()
    return this.dijalankan
  }

  private async eksekusi(): Promise<HasilData> {
    const filterIn = this.filters.find((item) => Array.isArray(item) && item[1] === 'in' && Array.isArray(item[2]) && item[2].length === 0)
    if (filterIn && (this.aksi === 'select' || this.aksi === 'delete')) {
      if (this.mode === 'satu') {
        return kosong(null, 'JSON object requested, multiple (or no) rows returned')
      }
      return { data: this.mode === 'mungkin' ? null : [], error: null, count: 0 }
    }

    const { json, pesan, status } = await kirim({
      action: this.aksi,
      table: this.tabel,
      columns: this.kolom,
      filters: this.filters,
      order: this.orders,
      limit: this.limitVal,
      offset: this.offsetVal,
      values: this.nilai,
      count: this.hanyaHitung,
      onConflict: this.konflik,
    })

    if (pesan) {
      const kodeHttp = status > 0 ? String(status) : undefined
      return kosong(
        this.mode === 'banyak' && !this.hanyaHitung ? [] : null,
        sesuaikanPesan(pesan, this.tabel),
        kodeHttp,
      )
    }

    if (this.hanyaHitung) {
      const count = Number(json?.count ?? 0)
      return { data: null, error: null, count: Number.isFinite(count) ? count : 0 }
    }

    const mentah = json?.data
    const baris = Array.isArray(mentah) ? mentah : mentah == null ? [] : [mentah]

    if (this.aksi !== 'select') {
      siarkanPerubahan(this.tabel)
    }

    if (this.mode === 'banyak') {
      return { data: baris, error: null, count: baris.length }
    }
    if (baris.length === 1) {
      return { data: baris[0], error: null, count: 1 }
    }
    if (this.mode === 'mungkin' && baris.length === 0) {
      return { data: null, error: null, count: 0 }
    }
    return kosong(null, 'JSON object requested, multiple (or no) rows returned')
  }
}

function pecahOr(klausa: string) {
  const hasil: string[] = []
  let buf = ''
  let kutip = false
  for (const ch of klausa) {
    if (ch === '"') {
      kutip = !kutip
      buf += ch
      continue
    }
    if (ch === ',' && !kutip) {
      if (buf.trim()) hasil.push(buf.trim())
      buf = ''
      continue
    }
    buf += ch
  }
  if (buf.trim()) hasil.push(buf.trim())
  return hasil
}

function bacaBerkas(blob: Blob) {
  return new Promise<string>((selesai, gagal) => {
    const pembaca = new FileReader()
    pembaca.onload = () => {
      const teks = String(pembaca.result || '')
      const koma = teks.indexOf(',')
      selesai(koma >= 0 ? teks.slice(koma + 1) : teks)
    }
    pembaca.onerror = () => gagal(new Error('Berkas tidak dapat dibaca.'))
    pembaca.readAsDataURL(blob)
  })
}

export const supabase = {
  from(tabel: string) {
    return new PembangunKueri(tabel)
  },
  channel(nama: string) {
    return new KanalLokal(nama)
  },
  removeChannel(kanal: KanalLokal) {
    kanal.lepas()
    return Promise.resolve('ok' as const)
  },
  storage: {
    from(bucket: string) {
      return {
        async upload(path: string, blob: Blob, opsi?: { contentType?: string; upsert?: boolean }) {
          let content_base64 = ''
          try {
            content_base64 = await bacaBerkas(blob)
          } catch (error) {
            return { data: null, error: galat(error instanceof Error ? error.message : 'Berkas tidak dapat dibaca.') }
          }
          const { json, pesan } = await kirim({
            action: 'storage_upload',
            bucket,
            path,
            content_base64,
            content_type: opsi?.contentType || blob.type || 'application/octet-stream',
            upsert: Boolean(opsi?.upsert),
          })
          if (pesan) return { data: null, error: galat(sesuaikanPesan(pesan, bucket)) }
          const body = (json?.data ?? null) as { path?: string; publicUrl?: string | null } | null
          const pathTersimpan = body?.path || path
          const publicUrl =
            (body?.publicUrl && String(body.publicUrl).trim()) ||
            supabase.storage.from(bucket).getPublicUrl(pathTersimpan).data.publicUrl
          return { data: { path: pathTersimpan, publicUrl }, error: null }
        },
        getPublicUrl(path: string) {
          const aman = path
            .split('/')
            .filter(Boolean)
            .map((bagian) => encodeURIComponent(bagian))
            .join('/')
          return { data: { publicUrl: `${dasarApi()}/uploads/${encodeURIComponent(bucket)}/${aman}` } }
        },
      }
    },
  },
}

export type KanalData = KanalLokal
