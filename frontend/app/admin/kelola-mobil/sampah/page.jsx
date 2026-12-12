import PanelAdmin from "@/components/admin/PanelAdmin";
import Sampah from "@/components/admin/mobil/Sampah";

export const metadata = { title: "Tempat Sampah - Admin GantengnyaJatim Group" };

export default function HalamanSampah() {
  return (
    <PanelAdmin aktif="kelola-mobil">
      <main className="main">
        <header>
          <h1>Tempat Sampah</h1>
          <p>Tipe dan unit yang dihapus. Pulihkan sebelum dibuang permanen.</p>
        </header>
        <Sampah />
      </main>
    </PanelAdmin>
  );
}
