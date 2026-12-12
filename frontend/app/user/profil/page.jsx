import Halaman from "@/components/Halaman";
import Profil from "@/components/profil/Profil";

import PreloadHero from "@/components/PreloadHero";
export const metadata = { title: "Edit Profile" };

export default function HalamanProfil() {
  return (
    <Halaman akses="user">
      <PreloadHero />
      <section className="hero banner">
        <h1>
          {"EDIT "}
          <span>PROFIL</span>
        </h1>
      </section>
      <main className="wrap wrap-sempit">
        <Profil />
      </main>
    </Halaman>
  );
}
