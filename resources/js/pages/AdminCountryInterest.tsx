import { Link, router } from "@inertiajs/react";
import { t, useLocale } from "../i18n";
import { AuthStatus } from "../components/KeeperAuthShell";
import "../../css/admin-dashboard.css";

type Group = { country: string; city: string; goalkeepers: number; organizers: number; contacts: number; lastAt: string | null };
type Item = { id: number; country: string; city: string; role: "goalkeeper" | "organizer"; contact: string | null; createdAt: string };
type Props = { total: number; countries: { country: string; total: number }[]; groups: Group[]; recent: Item[] };

/** A city is worth opening once enough goalkeepers and organisers have asked for it. */
const READY_GOALKEEPERS = 5;
const READY_ORGANIZERS = 15;
const date = (value: string) => new Intl.DateTimeFormat(undefined, { dateStyle: "medium" }).format(new Date(value.replace(" ", "T")));

export default function AdminCountryInterest({ total, countries, groups, recent }: Props) {
  useLocale();
  const remove = (item: Item) => {
    if (!window.confirm(t("Ta fshish këtë kërkesë? Nëse ka kontakt, fshihet edhe ai. Kjo nuk kthehet mbrapsht."))) return;
    router.delete(`/admin/country-interest/${item.id}`, { preserveScroll: true });
  };

  return <main className="page-main dashboard-page admin-dashboard">
    <div className="dash-top section"><div><span>{t("ADMINISTRIMI")}</span><h1>{t("Interesi për shtete të reja")}</h1><p>{t("Kush kërkon Gjej portier jashtë Kosovës, Shqipërisë dhe Maqedonisë së Veriut. Hape një qytet kur ka të paktën :g portierë dhe :o organizatorë.", { g: READY_GOALKEEPERS, o: READY_ORGANIZERS })}</p></div><Link className="text-link" href="/admin">← {t("Paneli")}</Link></div>
    <section className="section country-interest-admin"><AuthStatus />
      <div className="country-interest-summary">
        <article className="panel"><span>{t("Kërkesa gjithsej")}</span><b>{total}</b></article>
        {countries.slice(0, 5).map(row => <article className="panel" key={row.country}><span>{row.country}</span><b>{row.total}</b></article>)}
      </div>

      <article className="panel"><div className="panel-head"><div><h2>{t("Sipas qytetit")}</h2><span>{t("Renditur sipas numrit të kërkesave")}</span></div></div>
        {groups.length === 0 ? <p className="admin-empty">{t("Ende s'ka kërkesa.")}</p>
          : <div className="admin-table-wrap"><table className="admin-table"><thead><tr><th>{t("Shteti")}</th><th>{t("Qyteti")}</th><th>🧤 {t("Portierë")}</th><th>⚽ {t("Organizatorë")}</th><th>{t("Me kontakt")}</th><th>{t("E fundit")}</th><th /></tr></thead>
            <tbody>{groups.map(row => {
              const ready = row.goalkeepers >= READY_GOALKEEPERS && row.organizers >= READY_ORGANIZERS;
              return <tr key={`${row.country}|${row.city}`}><td>{row.country}</td><td><strong>{row.city}</strong></td><td>{row.goalkeepers}</td><td>{row.organizers}</td><td>{row.contacts}</td><td>{row.lastAt ? date(row.lastAt) : "—"}</td>
                <td>{ready ? <span className="interest-ready">{t("Gati për hapje")}</span> : row.goalkeepers < READY_GOALKEEPERS && row.organizers >= READY_ORGANIZERS ? <span className="interest-needs">{t("Duhen portierë")}</span> : null}</td></tr>;
            })}</tbody></table></div>}
      </article>

      <article className="panel"><div className="panel-head"><div><h2>{t("Kërkesat e fundit")}</h2><span>{t("Kontaktet përdoren vetëm për ta njoftuar personin kur hapet qyteti.")}</span></div></div>
        {recent.length === 0 ? <p className="admin-empty">{t("Ende s'ka kërkesa.")}</p>
          : <ul className="admin-record-list">{recent.map(item => <li key={item.id}><div><strong>{item.city}, {item.country}</strong><span>{item.role === "goalkeeper" ? `🧤 ${t("Portier")}` : `⚽ ${t("Organizator")}`}{item.contact && <> · {item.contact}</>}</span></div><div className="interest-row-actions"><time dateTime={item.createdAt}>{date(item.createdAt)}</time><button type="button" className="text-link" onClick={() => remove(item)}>{t("Fshi")}</button></div></li>)}</ul>}
      </article>
    </section>
  </main>;
}
