"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSearchParams } from "next/navigation";
import { api } from "@/lib/api";
import KirimUlang from "./KirimUlang";

// Dibuka dari tautan di email: /verifikasi-email?token=...
export default function Verifikasi() {
  const params = useSearchParams();
  const token = params.get("token");
  const emailUrl = params.get("email");
  const [galat, setGalat] = useState(null);
  const [berhasil, setBerhasil] = useState(false);

  useEffect(() => {
    if (!token) return;
    api.post("/auth/verifikasi-email", { json: { token }, auth: false }).then(
      (res) => {
        setBerhasil(true);
        // Beri tahu tab Cek Email di browser yang sama. Email belum dikirim back-end, jadi null kecuali ada di alamat/respons.
        try {
          if (typeof BroadcastChannel !== "undefined") {
            const kanal = new BroadcastChannel("verifikasi-email");
            kanal.postMessage({ terverifikasi: true, email: res?.data?.email || emailUrl || null });
            kanal.close();
          }
        } catch {
          // sinyal antar tab hanya kemudahan; tombol Lanjut ke Login tetap ada
        }
      },
      (err) => setGalat(err),
    );
  }, [token, emailUrl]);

  if (berhasil) {
    return (
      <div className="tengah">
        <div className="kosong" style={{ padding: "8px 0 16px" }}>
          <div className="ikon" aria-hidden="true">
            ✅
          </div>
        </div>
        <div className="alert sukses" role="status">
          Email berhasil diverifikasi. Anda bisa menutup tab ini dan kembali ke halaman sebelumnya.
        </div>
        <p>
          <Link className="btn blok" href="/masuk?verif=1">
            Lanjut ke Login
          </Link>
        </p>
      </div>
    );
  }
  if (token && !galat) {
    return (
      <p className="memuat tengah" role="status">
        Memverifikasi email...
      </p>
    );
  }
  return (
    <div className="tengah">
      <div className="kosong" style={{ padding: "8px 0 16px" }}>
        <div className="ikon" aria-hidden="true">
          ⚠️
        </div>
      </div>
      <div className="alert galat" role="alert">
        {galat?.status === 0 ? galat.message : "Tautan verifikasi tidak valid atau sudah kedaluwarsa (berlaku 10 menit)."}
      </div>
      <p>Minta tautan baru dengan email yang Anda pakai saat mendaftar.</p>
      <KirimUlang pakaiIsian />
      <p className="kecil" style={{ marginTop: "16px" }}>
        <Link className="tautan" href="/masuk">
          Kembali ke Login
        </Link>
      </p>
    </div>
  );
}
