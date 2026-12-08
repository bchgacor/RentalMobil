"use client";

import { useEffect } from "react";
import { useRouter, useSearchParams } from "next/navigation";

// Di halaman Cek Email: menunggu sinyal dari tab /verifikasi-email (BroadcastChannel), lalu pindah ke login.
export default function PantauVerifikasi() {
  const router = useRouter();
  const email = (useSearchParams().get("email") || "").trim().toLowerCase();

  useEffect(() => {
    if (typeof BroadcastChannel === "undefined") return;
    let kanal;
    try {
      kanal = new BroadcastChannel("verifikasi-email");
      kanal.onmessage = (e) => {
        if (!e.data?.terverifikasi) return;
        const dari = String(e.data.email || "")
          .trim()
          .toLowerCase();
        // shortcut: respons verifikasi belum memuat email, jadi sinyal tanpa email diterima apa adanya; upgrade bila back-end menambahkan email ke tautan atau respons
        if (dari && dari !== email) return; // email lain, bukan yang sedang ditunggu
        router.replace("/masuk?verif=1");
      };
    } catch {
      return; // tanpa BroadcastChannel pengguna tetap bisa login manual
    }
    return () => kanal.close();
  }, [email, router]);

  return null;
}
