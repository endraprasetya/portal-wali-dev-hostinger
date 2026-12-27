/**
 * Produksi: pakai `npm run build` → `next build --webpack`.
 * Next.js 16 default Turbopack + Tailwind v4 (`app/globals.css`) dapat panic di CI/Hostinger.
 *
 * @type {import('next').NextConfig}
 */
const nextConfig = {
  typescript: {
    ignoreBuildErrors: true,
  },
  experimental: {
    staleTimes: {
      dynamic: 30,
    },
  },
  images: {
    unoptimized: true,
  },
}

export default nextConfig
