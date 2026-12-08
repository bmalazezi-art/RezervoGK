import { Link, router } from "@inertiajs/react";
import { useState } from "react";
import { t, useLocale } from "../i18n";
import { AuthStatus } from "../components/KeeperAuthShell";
import { displayDate, weekdayShort } from "../lib/dates";
import "../../css/admin-dashboard.css";

type Item = { id: number; date: string; time: string; city: string | null; venue: string | null; sameDay: string[]; contacts: number; keeper: { id: number; name: string; city: string | null; photo: string } };

type KeeperRow = { id: number; name: string; city: string | null; recorded: number; week: number; played: number; upcoming: number; unconfirmed: number; cancelled: number; last: string };
type Recent = { id: number; keeperId: number; keeper: string; city: string | null; date: string; time: string; recordedOn: string; recordedAt: string; status: keyof typeof statuses };
type Props = {
  matches: Item[]; search: string; days: { date: string; count: number }[]; recent: Recent[];
  totals: { today: number; week: number; recorded: number; played: number; keepers: number; allKeepers: number };
  keepers: { data: KeeperRow[]; prev_page_url: string | null; next_page_url: string | null };
};
const statuses = { completed: "E luajtur", upcoming: "E ardhshme", unconfirmed: "Pa konfirmuar", cancelled: "E anuluar", review: "Pret miratim" };

export default function AdminMatches({ matches, search, days, recent, totals, keepers }: Props) {
  useLocale();
  const [name, setName] = useState(search);
  const maxDay = Math.max(1, ...days.map(day => day.count));
  const review = (item: Item, decision: "approve" | "reject") => router.patch(`/admin/matches/${item.id}`, { decision }, { preserveScroll: true });
  return <main className="page-main dashboard-page admin-dashboard">
    <div className="dash-top section"><div><span>{t("ADMINISTRIMI")}</span><h1>{t("Rezervimet")}</h1><p>{t("Sa e përdorin portierët butonin „U rezervova“ dhe sa ndeshje kanë luajtur.")}</p></div></div>
    <section className="section admin-verifications"><AuthStatus />
      {matches.length > 0 && <><div className="panel-head"><div><h2>{t("Rezervimet për miratim")}</h2><span>{t("Rezervimi i tretë i një portieri në të njëjtën ditë pret këtu. Pa miratim nuk shfaqet dhe nuk numërohet.")}</span></div></div>
        <div className="verification-queue">{matches.map(item => <article className="panel verification-queue-item" key={item.id}>
          <header><img className="verification-profile-photo" src={item.keeper.photo} alt="" /><div>
            <h2><Link href={`/admin/goalkeepers/${item.keeper.id}`}>{item.keeper.name}</Link></h2>
            <p><strong>{displayDate(item.date)} · {item.time}</strong> · {[item.city, item.venue].filter(Boolean).join(" · ")}</p>
            <p>{t("Atë ditë ka edhe: :matches", { matches: item.sameDay.join(", ") || "-" })}</p>
            <p>{t("Kontakte në faqe në 7 ditët para ndeshjes: :count", { count: item.contacts })}</p>
          </div></header>
          <div className="verification-review-actions"><button className="btn btn-primary" type="button" onClick={() => review(item, "approve")}>{t("Mirato")}</button><button className="btn btn-outline" type="button" onClick={() => review(item, "reject")}>{t("Refuzo")}</button></div>
        </article>)}</div></>}
      <div className="admin-overview-metrics match-metrics">
        {([["Shënuar sot", totals.today], ["7 ditët e fundit", totals.week], ["Rezervime gjithsej", totals.recorded], ["Ndeshje të luajtura", totals.played], ["Portierë që e përdorin", `${totals.keepers} / ${totals.allKeepers}`]] as [string, string | number][]).map(([label, value]) => <article className="panel admin-overview-metric" key={label}><span>{t(label)}</span><strong>{value}</strong></article>)}
      </div>
      <article className="panel"><div className="panel-head"><div><h2>{t("Sipas portierit")}</h2><span>{t("Krejt koha, prej atij që e përdor më së shumti.")}</span></div></div>
        <form className="match-search" onSubmit={event => { event.preventDefault(); router.get("/admin/matches", name.trim() ? { search: name.trim() } : {}, { preserveScroll: true, preserveState: true }); }}><input type="search" value={name} maxLength={100} aria-label={t("Kërko sipas emrit")} placeholder={t("Kërko sipas emrit")} onChange={event => setName(event.target.value)} /><button className="btn btn-outline" type="submit">{t("Kërko")}</button></form>
        {keepers.data.length ? <div className="admin-table-wrap"><table className="admin-user-table match-table"><thead><tr><th>{t("Portieri")}</th><th>{t("U rezervova")}</th><th>{t("Të luajtura")}</th><th>{t("Të ardhshme")}</th><th>{t("Pa konfirmuar")}</th><th>{t("Të anuluara")}</th><th>{t("7 ditët e fundit")}</th><th>{t("Hera e fundit")}</th></tr></thead>
          <tbody>{keepers.data.map(row => <tr key={row.id}><td><Link href={`/admin/goalkeepers/${row.id}`}>{row.name}</Link><small>{row.city}</small></td><td><strong>{row.recorded}</strong></td><td><strong>{row.played}</strong></td><td>{row.upcoming}</td><td>{row.unconfirmed}</td><td>{row.cancelled}</td><td>{row.week}</td><td>{displayDate(row.last)}</td></tr>)}</tbody></table></div> : <p className="admin-empty">{search ? t("Asnjë portier me këtë emër nuk ka rezervime.") : t("Ende s'ka rezervime.")}</p>}
        <nav className="admin-pagination" aria-label={t("Faqet e profileve")}>{keepers.prev_page_url && <Link href={keepers.prev_page_url}>{t("Më parë")}</Link>}{keepers.next_page_url && <Link href={keepers.next_page_url}>{t("Më pas")}</Link>}</nav>
      </article>
      <article className="panel"><div className="panel-head"><div><h2>{t("Rezervime sipas ditës")}</h2><span>{t("Sa herë u shënua „U rezervova“ në 14 ditët e fundit.")}</span></div></div>
        <ul className="admin-analytics-bars">{days.map(day => <li key={day.date}><span>{weekdayShort(day.date)} {displayDate(day.date)}</span><div className="admin-analytics-bar-track"><i style={{ width: `${day.count / maxDay * 100}%` }} /></div><strong>{day.count}</strong></li>)}</ul>
      </article>
      {recent.length > 0 && <article className="panel"><div className="panel-head"><div><h2>{t("Rezervimet e fundit")}</h2></div></div>
        <ul className="match-recent">{recent.map(row => <li key={row.id}><div><Link href={`/admin/goalkeepers/${row.keeperId}`}>{row.keeper}</Link><span>{[`${displayDate(row.date)} ${row.time}`, row.city].filter(Boolean).join(" · ")}</span></div><div><b className={`is-${row.status}`}>{t(statuses[row.status])}</b><small>{t("Shënuar më :date", { date: `${displayDate(row.recordedOn)} ${row.recordedAt}` })}</small></div></li>)}</ul>
      </article>}
      <p className="admin-system-note">{t("Numërohen edhe rezervimet e anuluara, por jo ato që portieri i ka fshirë. Pa konfirmuar: dita kaloi, por portieri ende s'ka shënuar se u luajt.")}</p>
    </section>
  </main>;
}
