/** @type {import('next').NextConfig} */
const nextConfig = {
  /* config options here */
  cacheComponents: true,
  partialPrefetching: true,
  // Login admin dan pelanggan memakai satu halaman (/masuk); alamat lama tetap bisa dibuka.
  async redirects() {
    return [{ source: "/admin/masuk", destination: "/masuk", permanent: false }];
  },
};

export default nextConfig;
