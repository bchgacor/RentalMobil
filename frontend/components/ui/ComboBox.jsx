"use client";

import { useEffect, useId, useMemo, useState } from "react";

// Combobox buatan sendiri (pengganti datalist dan select bawaan browser).
// ketat=true : nilai harus salah satu opsi (provinsi); teks yang diketik baru dipakai bila cocok saat fokus pergi.
// ketat=false: teks bebas, opsi hanya saran (kabupaten/kota); setiap ketikan langsung jadi nilai.
// kosongTeks : isi panel bila tidak ada opsi sama sekali (mis. provinsi belum dipilih).
export default function ComboBox({ id, value, onChange, opsi, ketat = false, kosongTeks = "", ...sisa }) {
  const uid = useId();
  const idDaftar = `${uid}-daftar`;
  const [buka, setBuka] = useState(false);
  const [kueri, setKueri] = useState(""); // kosong = belum mengetik, tampilkan semua opsi
  const [ketik, setKetik] = useState(null); // teks sementara (mode ketat) sebelum dipilih
  const [aktif, setAktif] = useState(-1);

  const tampil = ketik ?? value;
  const cocok = useMemo(() => {
    const q = kueri.trim().toLowerCase();
    return q ? opsi.filter((o) => o.toLowerCase().includes(q)) : opsi;
  }, [opsi, kueri]);

  useEffect(() => {
    if (buka && aktif >= 0) document.getElementById(`${uid}-${aktif}`)?.scrollIntoView({ block: "nearest" });
  }, [buka, aktif, uid]);

  function tutup() {
    setBuka(false);
    setAktif(-1);
    setKueri("");
    if (ketat && ketik !== null) {
      const t = ketik.trim().toLowerCase();
      if (!t) onChange("");
      else {
        const sama = opsi.find((o) => o.toLowerCase() === t);
        if (sama) onChange(sama);
      }
      setKetik(null); // tampilan kembali ke nilai yang sah
    }
  }

  function pilih(o) {
    onChange(o);
    setKetik(null);
    setKueri("");
    setBuka(false);
    setAktif(-1);
  }

  function onInput(e) {
    const v = e.target.value;
    if (ketat) setKetik(v);
    else onChange(v);
    setKueri(v);
    setBuka(true);
    const q = v.trim().toLowerCase();
    setAktif(ketat && q && opsi.some((o) => o.toLowerCase().includes(q)) ? 0 : -1);
  }

  function onKeyDown(e) {
    if (e.key === "ArrowDown" || e.key === "ArrowUp") {
      e.preventDefault();
      if (!buka) {
        setBuka(true);
        setAktif(Math.max(0, cocok.indexOf(value)));
        return;
      }
      if (!cocok.length) return;
      setAktif((a) => (e.key === "ArrowDown" ? Math.min(a + 1, cocok.length - 1) : Math.max(a - 1, 0)));
    } else if (e.key === "Enter") {
      if (buka && aktif >= 0 && cocok[aktif]) {
        e.preventDefault(); // memilih saran, bukan mengirim form
        pilih(cocok[aktif]);
      } else if (buka) tutup();
    } else if (e.key === "Escape" && buka) {
      e.preventDefault();
      e.stopPropagation();
      tutup();
    }
  }

  return (
    <div className="kombo">
      <input
        {...sisa}
        id={id}
        type="text"
        role="combobox"
        aria-expanded={buka}
        aria-controls={idDaftar}
        aria-autocomplete="list"
        aria-activedescendant={buka && aktif >= 0 ? `${uid}-${aktif}` : undefined}
        autoComplete="off"
        value={tampil}
        onChange={onInput}
        onKeyDown={onKeyDown}
        onFocus={() => setBuka(true)}
        onClick={() => setBuka(true)}
        onBlur={tutup}
      />
      <span className="kombo-panah" aria-hidden="true" />
      {buka && (
        <ul
          id={idDaftar}
          role="listbox"
          className="kombo-daftar"
          aria-label={sisa["aria-label"] || undefined}
          onMouseDown={(e) => e.preventDefault()} /* fokus tetap di input, termasuk saat menggeser daftar */
        >
          {cocok.length ? (
            cocok.map((o, i) => (
              <li
                key={o}
                id={`${uid}-${i}`}
                role="option"
                aria-selected={o === value}
                className={`kombo-item${i === aktif ? " aktif" : ""}${o === value ? " dipilih" : ""}`}
                onMouseMove={() => aktif !== i && setAktif(i)}
                onClick={() => pilih(o)}
              >
                {o}
              </li>
            ))
          ) : (
            <li className="kombo-kosong" role="option" aria-disabled="true" aria-selected="false">
              {opsi.length || !kosongTeks ? "Tidak ditemukan" : kosongTeks}
            </li>
          )}
        </ul>
      )}
    </div>
  );
}
