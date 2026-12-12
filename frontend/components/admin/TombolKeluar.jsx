"use client";

import { SignOut } from "@phosphor-icons/react";
import { useSesi } from "@/components/sesi/SesiProvider";

// Tombol Keluar admin: memanggil POST /auth/logout lalu kembali ke halaman login.
export default function TombolKeluar({ className }) {
  const { keluar } = useSesi();
  return (
    <a
      className={className}
      href="/masuk"
      onClick={(e) => {
        e.preventDefault();
        keluar();
      }}
    >
      <SignOut size={18} aria-hidden="true" />
      <span>Keluar</span>
    </a>
  );
}
