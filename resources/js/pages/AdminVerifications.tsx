import { Link, router } from "@inertiajs/react";
import { t, useLocale } from "../i18n";
import { AuthStatus } from "../components/KeeperAuthShell";
import "../../css/admin-dashboard.css";

type Status = "pending" | "approved" | "rejected";
type Item = {
  id: number;
  profile: { id: number; name: string; url: string; photo: string; city: string | null; country: string | null; isVerified: boolean };
  account: { name: string; email: string } | null;
  submittedAt: string; reviewedAt: string | null; reviewer: string | null; reviewNote: string | null;
  hasDocument: boolean; hasSelfie: boolean;
};
type Props = { status: Status; counts: Partial<Record<Status, number>>; requests: Item[] };

const date = (value: string) => new Intl.DateTimeFormat(undefined, { dateStyle: "medium", timeStyle: "short" }).format(new Date(value));
const tabs: [Status, string][] = [["pending", "Në shqyrtim"], ["approved", "Të pranuara"], ["rejected", "Të refuzuara"]];

export default function AdminVerifications({ status, counts, requests }: Props) {
  useLocale();
  const documentUrl = (item: Item, selfie = false) => `/admin/goalkeepers/${item.profile.id}/verification-document${selfie ? "?kind=selfie" : ""}`;
  const review = (item: Item, decision: "approve" | "reject") => {
    const suggested = decision === "approve" ? t("Fytyra, fotografia dhe emri përputhen me profilin.") : "";
    const note = window.prompt(t("Shëno arsyen e vendimit (minimumi 10 karaktere). Mos përfshi të dhëna nga letërnjoftimi."), suggested);
    if (note === null) return;
    if (note.trim().length < 10) { window.alert(t("Arsyeja duhet të ketë të paktën 10 karaktere.")); return; }
    router.patch(`/admin/goalkeepers/${item.profile.id}/verification`, { decision, note }, { preserveScroll: true });
  };
  const deletePhotos = (item: Item) => {
    if (!window.confirm(t("T'i fshish përgjithmonë letërnjoftimin dhe selfie-n e këtij portieri? Kjo nuk kthehet mbrapsht. Shenja e verifikimit mbetet; hiqe veçmas nëse duhet."))) return;
    const reason = window.prompt(t("Pse po i fshin fotografitë? P.sh. «Portieri e kërkoi me email më 29.11.» (të paktën 10 karaktere)"));
    if (reason === null) return;
    if (reason.trim().length < 10) { window.alert(t("Arsyeja duhet të ketë të paktën 10 karaktere.")); return; }
    router.delete(`/admin/goalkeepers/${item.profile.id}/verification-photos`, { data: { reason }, preserveScroll: true });
  };
  const photo = (item: Item, selfie: boolean) => {
    const present = selfie ? item.hasSelfie : item.hasDocument;
    const label = selfie ? t("Selfie me letërnjoftim") : t("Letërnjoftimi");
    return present
      ? <a className="verification-shot" href={documentUrl(item, selfie)} target="_blank" rel="noopener noreferrer" title={t("Hape në madhësi të plotë")}><img src={documentUrl(item, selfie)} alt={label} loading="lazy" /><span>{label}</span></a>
      : <div className="verification-shot is-missing"><span>{label}</span><small>{t("Nuk ruhet")}</small></div>;
  };

  return <main className="page-main dashboard-page admin-dashboard">
    <div className="dash-top section"><div><span>{t("ADMINISTRIMI")}</span><h1>{t("Verifikimet e profileve")}</h1><p>{t("Krahaso fytyrën në selfie me fotografinë në letërnjoftim dhe me profilin, pastaj prano ose refuzo, pa i hapur portierët një nga një.")}</p></div></div>
    <section className="section admin-verifications"><AuthStatus />
      <nav className="admin-verification-tabs" aria-label={t("Statusi i kërkesave")}>
        {tabs.map(([key, label]) => <Link key={key} href={`/admin/verifications${key === "pending" ? "" : `?status=${key}`}`} className={status === key ? "is-active" : ""} preserveScroll>{t(label)} <b>{counts[key] ?? 0}</b></Link>)}
      </nav>
      {requests.length === 0 ? <article className="panel"><p className="admin-empty">{status === "pending" ? t("S'ka kërkesa në shqyrtim. 🎉") : t("S'ka kërkesa këtu.")}</p></article>
        : <div className="verification-queue">{requests.map(item => <article className="panel verification-queue-item" key={item.id}>
          <header>
            <img className="verification-profile-photo" src={item.profile.photo} alt="" />
            <div>
              <h2><Link href={`/admin/goalkeepers/${item.profile.id}`}>{item.profile.name}</Link>{item.profile.isVerified && <span className="verified-badge">✓ {t("I verifikuar")}</span>}</h2>
              <p>{[item.profile.city, item.profile.country && t(item.profile.country)].filter(Boolean).join(", ")}{item.account && <> · {item.account.email}</>}</p>
              <p>{t("Dërguar më :date", { date: date(item.submittedAt) })}{item.reviewedAt && <> · {t(status === "approved" ? "Pranuar më :date" : "Refuzuar më :date", { date: date(item.reviewedAt) })}{item.reviewer && <> · {item.reviewer}</>}</>}</p>
            </div>
            <a className="text-link" href={item.profile.url} target="_blank" rel="noopener noreferrer">{t("Profili publik ↗")}</a>
          </header>
          <div className="verification-shots">
            <div className="verification-shot is-profile"><img src={item.profile.photo} alt={t("Fotografia e profilit")} loading="lazy" /><span>{t("Fotografia e profilit")}</span></div>
            {photo(item, false)}
            {photo(item, true)}
          </div>
          {item.reviewNote && <p className="verification-review-note">{item.reviewNote}</p>}
          <div className="verification-review-actions">
            {status === "pending" ? <>
              <button className="btn btn-primary" type="button" disabled={!item.hasDocument} onClick={() => review(item, "approve")}>{t("Prano dhe verifiko")}</button>
              <button className="btn btn-outline" type="button" onClick={() => review(item, "reject")}>{t("Refuzo kërkesën")}</button>
            </> : (item.hasDocument || item.hasSelfie) && <button className="btn btn-danger" type="button" onClick={() => deletePhotos(item)}>{t("Fshi fotografitë")}</button>}
          </div>
        </article>)}</div>}
      <p className="admin-system-note">{t("Fotografitë hapen vetëm për administratorët dhe çdo hapje regjistrohet në historinë e profilit.")}</p>
    </section>
  </main>;
}
