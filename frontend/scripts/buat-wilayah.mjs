// Dipakai sekali untuk membuat lib/wilayah.js dari data publik (tanpa fetch saat runtime).
// Sumber: github.com/cahyadsn/wilayah (MIT), db/wilayah.sql, data Kepmendagri No 300.2.2-2138 Tahun 2025.
// Pakai: node scripts/buat-wilayah.mjs <jalur wilayah.sql>
import { readFileSync, writeFileSync } from "node:fs";

// Nama provinsi di sumber -> nama yang sudah tersimpan di data akun (jaga agar akun lama tetap cocok)
const NAMA_LAMA = { "Daerah Khusus Ibukota Jakarta": "DKI Jakarta", "Daerah Istimewa Yogyakarta": "DI Yogyakarta" };

const sumber = process.argv[2];
if (!sumber) throw new Error("Berikan jalur wilayah.sql");
const prov = new Map();
const wilayah = {};
for (const baris of readFileSync(sumber, "utf8").split(/\r?\n/)) {
  const m = /^\('(\d{2})(?:\.(\d{2}))?','(.*)'\)[,;]?$/.exec(baris);
  if (!m) continue;
  const [, p, k, nama] = m;
  const nm = nama.replace(/\'/g, "'");
  if (!k) {
    const n = NAMA_LAMA[nm] || nm;
    prov.set(p, n);
    wilayah[n] = [];
  } else wilayah[prov.get(p)].push(nm);
}
for (const k of Object.keys(wilayah)) wilayah[k].sort((a, b) => a.localeCompare(b, "id"));

const isi = `// Provinsi dan kabupaten/kota Indonesia (38 provinsi) untuk isian domisili. Dibuat oleh scripts/buat-wilayah.mjs,
// jangan diedit tangan. Sumber: github.com/cahyadsn/wilayah (MIT), Kepmendagri No 300.2.2-2138 Tahun 2025.
export const WILAYAH = ${JSON.stringify(wilayah, null, 2)};

export const PROVINSI = Object.keys(WILAYAH);
`;
writeFileSync(new URL("../lib/wilayah.js", import.meta.url), isi);
console.log(Object.keys(wilayah).length, "provinsi");
