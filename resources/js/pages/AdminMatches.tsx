import { Link, router } from "@inertiajs/react";
import { t, useLocale } from "../i18n";
import { AuthStatus } from "../components/KeeperAuthShell";
import { displayDate } from "../lib/dates";
import "../../css/admin-dashboard.css";

type Item = { id: number; date: string; time: string; city: string | null; venue: string | null; sameDay: string[]; contacts: number; keeper: { id: number; name: string; city: string | null; photo: string } };

export default function AdminMatches({ matches }: { matches: Item[] }) {
  useLocale();
  const review = (item: Item, decision: "approve" | "reject") => router.patch(`/admin/matches/${item.id}`, { decision }, { preserveScroll: true });
  return <main className="page-main dashboard-page admin-dashboard">
    <div className="dash-top section"><div><span>{t("ADMINISTRIMI")}</span><h1>{t("Rezervimet për miratim")}</h1><p>{t("Rezervimi i tretë i një portieri në të njëjtën ditë pret këtu. Pa miratim nuk shfaqet dhe nuk numërohet.")}</p></div></div>
    <section className="section admin-verifications"><AuthStatus />
      {matches.length === 0 ? <article className="panel"><p className="admin-empty">{t("S'ka rezervime për miratim. 🎉")}</p></article>
        : <div className="verification-queue">{matches.map(item => <article className="panel verification-queue-item" key={item.id}>
          <header><img className="verification-profile-photo" src={item.keeper.photo} alt="" /><div>
            <h2><Link href={`/admin/goalkeepers/${item.keeper.id}`}>{item.keeper.name}</Link></h2>
            <p><strong>{displayDate(item.date)} · {item.time}</strong> · {[item.city, item.venue].filter(Boolean).join(" · ")}</p>
            <p>{t("Atë ditë ka edhe: :matches", { matches: item.sameDay.join(", ") || "-" })}</p>
            <p>{t("Kontakte në faqe në 7 ditët para ndeshjes: :count", { count: item.contacts })}</p>
          </div></header>
          <div className="verification-review-actions"><button className="btn btn-primary" type="button" onClick={() => review(item, "approve")}>{t("Mirato")}</button><button className="btn btn-outline" type="button" onClick={() => review(item, "reject")}>{t("Refuzo")}</button></div>
        </article>)}</div>}
    </section>
  </main>;
}
