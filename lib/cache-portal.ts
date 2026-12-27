import { revalidateTag } from 'next/cache'

/** Cache server per siswa (bukan CDN/edge publik). Sementara tanpa unstable_cache (Next 16 + cookies di wali-query). */
export async function cacheBagian<T>(
  idSiswa: string,
  bagian: string,
  muat: () => Promise<T>,
  simpan: (nilai: T) => boolean = () => true,
) {
  void idSiswa
  void bagian
  const nilai = await muat()
  if (!simpan(nilai)) return muat()
  return nilai
}

export function invalidateCachePortalWali(idSiswa: string, bagian?: string) {
  if (bagian) revalidateTag(`wali:${idSiswa}:${bagian}`)
  revalidateTag(`wali:${idSiswa}`)
}