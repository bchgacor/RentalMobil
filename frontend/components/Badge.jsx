import { st } from "@/lib/status";

// Label status berwarna. Pakai status (kunci dari API) atau jenis + children untuk label bebas.
// label: teks dari API (label_status_tampilan); peringatan: tagihan tambahan belum lunas.
export default function Badge({ status, jenis, children, label, peringatan }) {
  if (status)
    return <span className={`badge ${peringatan ? "tagihan" : st(status).badge}`}>{label || st(status).label}</span>;
  return <span className={`badge ${jenis}`}>{children}</span>;
}
