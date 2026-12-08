"use client";

import { useState } from "react";
import ComboBox from "@/components/ui/ComboBox";
import { GalatKolom, tandai } from "@/components/ui/Galat";
import { PROVINSI, WILAYAH } from "@/lib/wilayah";

// Provinsi (pilihan) dan kabupaten/kota (isian bebas dengan saran sesuai provinsi terpilih).
// onKota (opsional) dipanggil setiap nilai kota berubah, termasuk saat dikosongkan karena provinsi diganti.
export default function FieldDomisili({ galat, provinsi = "", kota = "", onKota }) {
  const [prov, setProv] = useState(provinsi);
  const [kt, setKt] = useState(kota);
  const saran = WILAYAH[prov] || [];

  function ubahKota(nilai) {
    setKt(nilai);
    onKota?.(nilai);
  }

  function ubahProvinsi(baru) {
    setProv(baru);
    // kota yang tidak ada di daftar provinsi baru dikosongkan agar tidak salah pasangan
    if (kt.trim() && !(WILAYAH[baru] || []).includes(kt.trim())) ubahKota("");
  }

  return (
    <>
      <div className="field">
        <label htmlFor="provinsi">Provinsi domisili</label>
        <ComboBox
          id="provinsi"
          name="provinsi"
          required
          ketat
          opsi={PROVINSI}
          value={prov}
          onChange={ubahProvinsi}
          placeholder="Pilih atau ketik provinsi"
          {...tandai(galat, "provinsi")}
        />
        <GalatKolom galat={galat} nama="provinsi" />
      </div>
      <div className="field">
        <label htmlFor="kota">Kabupaten/kota</label>
        <ComboBox
          id="kota"
          name="kota"
          maxLength={100}
          required
          opsi={saran}
          kosongTeks="Pilih provinsi dulu"
          value={kt}
          onChange={ubahKota}
          placeholder="Contoh: Kota Malang"
          {...tandai(galat, "kota")}
        />
        <p className="hint">
          Domisili Kota Malang, Kabupaten Malang, atau Kota Batu menentukan syarat jaminan sewa lepas kunci.
        </p>
        <GalatKolom galat={galat} nama="kota" />
      </div>
    </>
  );
}
