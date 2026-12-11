"use client";

import { useSearchParams } from "next/navigation";

// Lanjutan judul halaman pesan: jenis sewa dari ?jenis= (sama dengan yang dipakai FormPesan).
export function JenisSewa() {
  return <> · {useSearchParams().get("jenis") === "lepas_kunci" ? "LEPAS KUNCI" : "DENGAN SOPIR"}</>;
}
