// Verifikasi lib/wilayah.js. Pakai: node scripts/cek-wilayah.mjs
import assert from "node:assert/strict";
import { PROVINSI, WILAYAH } from "../lib/wilayah.js";

assert.equal(PROVINSI.length, 38, "harus 38 provinsi");
for (const p of ["Papua Selatan", "Papua Tengah", "Papua Pegunungan", "Papua Barat Daya"]) assert.ok(WILAYAH[p], p);
for (const k of ["Kota Malang", "Kabupaten Malang", "Kota Batu"])
  assert.ok(!PROVINSI.includes(k), `${k} bukan provinsi`);

let total = 0;
for (const [p, daftar] of Object.entries(WILAYAH)) {
  assert.ok(daftar.length >= 1, `${p} tanpa kota`);
  assert.equal(new Set(daftar).size, daftar.length, `${p} punya nama ganda`);
  for (const k of daftar) assert.match(k, /^(Kabupaten|Kota) /, `${p}: format nama ${k}`);
  total += daftar.length;
}
for (const k of ["Kota Samarinda", "Kota Balikpapan", "Kabupaten Kutai Kartanegara"])
  assert.ok(WILAYAH["Kalimantan Timur"].includes(k), k);
const jatim = WILAYAH["Jawa Timur"];
assert.equal(jatim.filter((k) => k.startsWith("Kabupaten ")).length, 29);
assert.equal(jatim.filter((k) => k.startsWith("Kota ")).length, 9);
for (const k of ["Kota Malang", "Kabupaten Malang", "Kota Batu"]) assert.ok(jatim.includes(k), k);
assert.ok(total >= 500 && total <= 530, `total ${total} tidak mendekati 514`);

console.log("OK", total, "kabupaten/kota");
for (const [p, d] of Object.entries(WILAYAH)) console.log(`${String(d.length).padStart(3)}  ${p}`);
