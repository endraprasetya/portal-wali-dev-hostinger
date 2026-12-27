/** Tailwind v4 — diproses saat `next build --webpack`, bukan Turbopack default Next 16. */
/** @type {import('postcss-load-config').Config} */
const config = {
  plugins: {
    '@tailwindcss/postcss': {},
  },
}

export default config
