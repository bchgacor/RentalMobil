import { Suspense } from "react";
import HalamanAdmin from "@/components/admin/HalamanAdmin";
import { KembaliKeDetail } from "@/components/admin/mobil/DetailTipe";
import FormTipe from "@/components/admin/mobil/FormTipe";

export const metadata = { title: "Ubah Tipe Mobil - Admin GantengnyaJatim Group" };

export default function HalamanUbahTipe() {
  return (
    <HalamanAdmin>
      <main className="halaman">
        <KembaliKeDetail />
        <Suspense fallback={<p className="memuat">Memuat...</p>}>
          <FormTipe />
        </Suspense>
      </main>
    </HalamanAdmin>
  );
}
