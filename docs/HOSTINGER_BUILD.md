# Build Node.js di Hostinger (portal-wali-dev)

## Gejala

`TurbopackInternalError` pada `[project]/app/globals.css`, sering dengan pesan aneh seperti *child node process exited with signal: null, status: 0*.

## Penyebab

- **Next.js 16** memakai **Turbopack secara default** untuk `next build` (bukan hanya `next dev`).
- Entry CSS proyek ini memakai **Tailwind CSS v4** lewat PostCSS (`@tailwindcss/postcss`), dengan rantai impor di `app/globals.css`:
  - `@import 'tailwindcss'`
  - `@import 'tw-animate-css'`
  - `@import 'shadcn/tailwind.css'`
  - `@custom-variant`, `@theme inline`, `@apply` di `@layer base`
- Rantai itu stabil di **Webpack + PostCSS**, tetapi masih rapuh di **Turbopack** (panic internal, bukan error CSS biasa).

`postcss.config.mjs` dan isi `globals.css` **tidak perlu diubah** untuk staging; cukup hindari Turbopack pada build produksi.

## Perbaikan yang dipakai repo ini

`package.json`:

```json
"build": "next build --webpack"
```

Build lokal dengan perintah ini **sukses**; output CSS/UX portal sama.

## Override di hPanel (jika build masih memanggil Turbopack)

Jika panel menjalankan `next build` tanpa `npm run build`:

1. **Website → Node.js** (situs portal-wali-dev).
2. **Build command** — set salah satu:
   - `npm run build` (disarankan; membaca skrip di atas), atau
   - `npx next build --webpack`
3. **Install command** tetap `npm install` (atau `pnpm install` jika Anda pakai pnpm di server).
4. Pastikan **devDependencies** ikut terpasang saat fase build (`@tailwindcss/postcss`, `tailwindcss`, `postcss`).

Setelah deploy ulang, log build harus menampilkan bundler **Webpack**, bukan Turbopack.

## Opsional (dev lokal)

`next dev` di Next 16 tetap Turbopack secara default. Jika dev lokal juga error di CSS, jalankan:

```bash
npx next dev --webpack
```

(Tidak wajib untuk Hostinger jika hanya `next build` yang gagal.)