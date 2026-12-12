import { Suspense } from "react";
import Halaman from "@/components/Halaman";
import { JenisSewa } from "@/components/pesan/JenisSewa";
import FormPesan from "@/components/pesan/FormPesan";

import PreloadHero from "@/components/PreloadHero";
export const metadata = { title: "Form Pesan" };

export default function HalamanPesan() {
  return (
    <Halaman aktif="katalog" gaya={["pesan"]}>
      <PreloadHero />
      <section className="hero banner">
        <h1>
          PESAN <span>MOBIL</span>
          <Suspense>
            <JenisSewa />
          </Suspense>
        </h1>
      </section>
      <main className="wrap">
        <Suspense fallback={<p className="memuat">Memuat...</p>}>
          <FormPesan />
        </Suspense>
      </main>
    </Halaman>
  );
}
