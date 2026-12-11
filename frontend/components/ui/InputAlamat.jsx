"use client";

import { useEffect, useId, useRef, useState } from "react";
import { api, sesi } from "@/lib/api";

// Kolom alamat dengan saran dari GET /tempat/cari. Teks bebas tetap sah; saran hanya mengisi kolom.
// Galat apa pun (429, 503, putus) tidak mengganggu: saran disembunyikan dan muncul keterangan kecil.
const MIN = 3;
const JEDA = 500;

const teksSaran = (s) => {
  const nama = (s.nama || "").trim();
  const alamat = (s.alamat || "").trim();
  return nama && alamat && alamat !== nama ? `${nama}, ${alamat}` : nama || alamat;
};

// Mode banyak: kolom berisi beberapa tujuan dipisah koma; hanya segmen terakhir dicari dan diganti.
const segmen = (v, banyak) => (banyak ? v.slice(v.lastIndexOf(",") + 1) : v);

export default function InputAlamat({ id, name, maxLength, banyak = false, ...sisa }) {
  const uid = useId();
  const idDaftar = `${uid}-daftar`;
  const [nilai, setNilai] = useState("");
  const [saran, setSaran] = useState([]);
  const [buka, setBuka] = useState(false);
  const [aktif, setAktif] = useState(-1);
  const [mati, setMati] = useState(false);
  const aktifRef = useRef(null); // AbortController permintaan terakhir
  const pilihRef = useRef(false); // teks hasil pilihan tidak memicu pencarian lagi

  useEffect(() => {
    aktifRef.current?.abort();
    const q = segmen(nilai, banyak).trim();
    if (pilihRef.current || q.length < MIN || !sesi.token()) {
      pilihRef.current = false;
      return;
    }
    const ac = new AbortController();
    aktifRef.current = ac;
    const t = setTimeout(async () => {
      try {
        const r = await api.get("/tempat/cari", {
          query: { q: q.slice(0, 100) },
          signal: ac.signal,
        });
        if (ac.signal.aborted) return;
        setSaran((r.data || []).slice(0, 5));
        setMati(false);
        setBuka(true);
        setAktif(-1);
      } catch {
        if (ac.signal.aborted) return;
        setSaran([]);
        setMati(true);
      }
    }, JEDA);
    return () => {
      clearTimeout(t);
      ac.abort();
    };
  }, [nilai, banyak]);

  function ubah(v) {
    setNilai(v);
    if (segmen(v, banyak).trim().length < MIN) {
      setSaran([]);
      setBuka(false);
      setMati(false);
    }
  }

  function pilih(s) {
    pilihRef.current = true;
    const awal = banyak && nilai.includes(",") ? `${nilai.slice(0, nilai.lastIndexOf(",") + 1)} ` : "";
    setNilai((awal + teksSaran(s)).slice(0, maxLength));
    setSaran([]);
    setBuka(false);
    setAktif(-1);
  }

  function onKeyDown(e) {
    const tampil = buka && saran.length > 0;
    if (e.key === "ArrowDown" || e.key === "ArrowUp") {
      if (!tampil) return;
      e.preventDefault();
      setAktif((a) => (e.key === "ArrowDown" ? Math.min(a + 1, saran.length - 1) : Math.max(a - 1, 0)));
    } else if (e.key === "Enter" && tampil && aktif >= 0) {
      e.preventDefault(); // memilih saran, bukan mengirim form
      pilih(saran[aktif]);
    } else if (e.key === "Escape" && tampil) {
      e.preventDefault();
      e.stopPropagation();
      setBuka(false);
      setAktif(-1);
    }
  }

  return (
    <>
      <div className="kombo">
        <input
          {...sisa}
          id={id}
          name={name}
          maxLength={maxLength}
          type="text"
          role="combobox"
          aria-expanded={buka && saran.length > 0}
          aria-controls={idDaftar}
          aria-autocomplete="list"
          aria-activedescendant={buka && aktif >= 0 ? `${uid}-${aktif}` : undefined}
          autoComplete="off"
          value={nilai}
          onChange={(e) => ubah(e.target.value)}
          onKeyDown={onKeyDown}
          onBlur={() => setBuka(false)}
          onFocus={() => saran.length && setBuka(true)}
        />
        {buka && saran.length > 0 && (
          <ul id={idDaftar} role="listbox" className="kombo-daftar" onMouseDown={(e) => e.preventDefault()}>
            {saran.map((s, i) => (
              <li
                key={`${s.lat},${s.lon},${i}`}
                id={`${uid}-${i}`}
                role="option"
                aria-selected={i === aktif}
                className={`kombo-item${i === aktif ? " aktif" : ""}`}
                onMouseMove={() => aktif !== i && setAktif(i)}
                onClick={() => pilih(s)}
              >
                <b>{s.nama}</b>
                {s.alamat && s.alamat !== s.nama && <span className="kecil abu"> {s.alamat}</span>}
              </li>
            ))}
          </ul>
        )}
      </div>
      {mati && <p className="hint">Saran alamat sedang tidak tersedia</p>}
    </>
  );
}
