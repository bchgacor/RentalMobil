// Gambar latar hero adalah penentu LCP dan baru ditemukan browser setelah CSS dimuat: minta lebih awal.
// Dipakai hanya di halaman yang punya <section className="hero ...">.
export default function PreloadHero() {
  return <link rel="preload" as="image" href="/img/hero.webp" type="image/webp" fetchPriority="high" />;
}
