import { Head, Link, router } from "@inertiajs/react";
import { useState } from "react";
import { t, useLocale } from "../i18n";
import { Button, Icon } from "../components/marketplace";
import { CityOptionsByCountry, CountryOptions } from "../components/CountryOptions";
import SponsorCard, { type Sponsor } from "../components/SponsorCard";
import { copyTextToClipboard } from "../lib/profileSharing";
import type { CityOption, CountryOption } from "../types/goalkeeper";
import "../../css/matches.css";

type Category = "top" | "active" | "booked" | "month";
type RankedKeeper = { position: number; id: number; name: string; url: string; photo: string; city: string; country: string; verified: boolean; bookings: number; activeWeeks: number; score: number };
type Filters = { category: Category; period: "all" | "month"; country_id: string; city_id: string };
type Props = {
  groups: { country: string | null; keepers: RankedKeeper[] }[]; previousWinner: RankedKeeper | null;
  rules: { backed: number; other: number; verified: number; recent: number; weeklyCap: number };
  cities: CityOption[]; countries: CountryOption[]; filters: Filters; shareTitle: string; shareDescription: string; sponsor?: Sponsor | null;
};

const categories: [Category, string][] = [["top", "Top 10"], ["active", "Më aktivët"], ["booked", "Më të rezervuarit"], ["month", "Portieri i muajit"]];

function RankRow({ keeper, category }: { keeper: RankedKeeper; category: Category }) {
  const [value, label] = category === "active" ? [keeper.activeWeeks, t("javë aktive")] : category === "booked" ? [keeper.bookings, t("rezervime")] : [keeper.score, t("pikë")];
  return <li><Link href={keeper.url} className={`rank-row${keeper.position <= 3 ? ` is-top rank-${keeper.position}` : ""}`}>
    <span className="rank-position">{keeper.position}</span>
    <img src={keeper.photo} alt="" loading="lazy" />
    <span className="rank-name"><strong>{keeper.name}{keeper.verified && <i title={t("Portier i verifikuar")}><Icon name="check" size={12} /><span className="sr-only">{t("Portier i verifikuar")}</span></i>}</strong><small>{keeper.city}, {t(keeper.country)}</small>{category !== "booked" && <small>{keeper.bookings} {t("rezervime")}</small>}</span>
    <span className="rank-value"><strong>{value}</strong><small>{label}</small></span>
  </Link></li>;
}

export default function Rankings({ groups, previousWinner, rules, cities, countries, filters, shareTitle, shareDescription, sponsor }: Props) {
  useLocale();
  const [shareStatus, setShareStatus] = useState("");
  const change = (patch: Partial<Filters>) => {
    const next = { ...filters, ...patch };
    router.get("/rankings", Object.fromEntries(Object.entries(next).filter(([key, value]) => value && !(key === "category" && value === "top") && !(key === "period" && (value === "all" || next.category === "month")))), { preserveScroll: true, preserveState: true });
  };
  const share = async () => {
    if (typeof navigator.share === "function") {
      try { await navigator.share({ title: shareTitle, url: window.location.href }); return; } catch (error) { if (error instanceof DOMException && error.name === "AbortError") return; }
    }
    setShareStatus(await copyTextToClipboard(window.location.href) ? t("Linku u kopjua.") : window.location.href);
  };
  const visibleCities = cities.filter(city => !filters.country_id || String(city.country_id) === filters.country_id);
  return <main className="page-main rankings-page">
    <Head title={shareTitle}><meta head-key="description" name="description" content={shareDescription} /></Head>
    <section className="browse-hero rankings-hero"><div className="eyebrow"><span /> {t("RENDITJA")}</div><h1>{t("Portierët më të mirë në fushë")}</h1><p>{t("Luaj, shëno rezervimet dhe ngjitu në renditje.")}</p><Button variant="outline" onClick={() => void share()}><Icon name="share" size={17} /> {t("Shpërndaje renditjen")}</Button><span className="rankings-share-status" role="status">{shareStatus}</span></section>
    <section className="section rankings-body">
      <nav className="rankings-tabs" aria-label={t("Llojet e renditjes")}>{categories.map(([id, label]) => <button type="button" key={id} aria-current={filters.category === id ? "page" : undefined} onClick={() => change({ category: id })}>{t(label)}</button>)}</nav>
      <div className="rankings-filters">
        <label><span>{t("Vendi")}</span><select value={filters.country_id} onChange={event => change({ country_id: event.target.value, city_id: "" })}><option value="">{t("Të gjitha vendet")}</option><CountryOptions countries={countries} /></select></label>
        <label><span>{t("Qyteti")}</span><select value={filters.city_id} onChange={event => change({ city_id: event.target.value })}><option value="">{t("Të gjitha qytetet")}</option>{filters.country_id ? visibleCities.map(city => <option key={city.id} value={city.id}>{city.name}</option>) : <CityOptionsByCountry cities={cities} countries={countries} />}</select></label>
        <label><span>{t("Periudha")}</span><select value={filters.period} disabled={filters.category === "month"} onChange={event => change({ period: event.target.value as Filters["period"] })}><option value="all">{t("Gjithë kohës")}</option><option value="month">{t("Këtë muaj")}</option></select></label>
      </div>
      {filters.category === "month" && previousWinner && <div className="rankings-winner"><span>🏆</span><p>{t("Portieri i muajit të kaluar")}<br /><Link href={previousWinner.url}>{previousWinner.name}</Link> · {previousWinner.city}</p></div>}
      {sponsor && <div className="sponsor-rank"><SponsorCard sponsor={sponsor} variant="row" /></div>}
      <div className="rankings-groups">{groups.map(group => <section className="panel rankings-group" key={group.country ?? "all"}>
        <h2>{group.country ? t("Top 10 në :country", { country: t(group.country) }) : t(categories.find(([id]) => id === filters.category)?.[1] ?? "Top 10")}</h2>
        {filters.category === "month" && <p>{t("Kryesuesi deri tani këtë muaj.")}</p>}
        {group.keepers.length > 0 ? <ol>{group.keepers.map(keeper => <RankRow key={keeper.id} keeper={keeper} category={filters.category} />)}</ol>
          : <div className="rankings-empty"><span>🧤</span><strong>{t("Vendi i parë është i lirë")}</strong><p>{t("Je portier? Shëno rezervimin e parë dhe dil këtu.")}</p><Link href="/dashboard">{t("Hap panelin")}</Link></div>}
      </section>)}</div>
      <details className="panel rankings-rules"><summary>{t("Si llogariten pikët?")}</summary><ul>
        <li>{t("+:points për çdo rezervim të përfunduar, kur profili ka pasur po aq kontakte në WhatsApp ose telefon.", { points: rules.backed })}</li>
        <li>{t("+:points për rezervimet e tjera të përfunduara.", { points: rules.other })}</li>
        <li>{t("+:points nëse profili është i verifikuar.", { points: rules.verified })}</li>
        <li>{t("+:points për një rezervim të luajtur në 30 ditët e fundit.", { points: rules.recent })}</li>
        <li>{t("Numërohen deri në :max rezervime në javë. Rezervimet shënohen vetëm për sot ose nesër, jo më vonë.", { max: rules.weeklyCap })}</li>
        <li>{t("Më aktivët renditen sipas javëve me të paktën një rezervim të luajtur.")}</li>
      </ul><p>{t("Rezervimet i shënojnë vetë portierët. Nëse sheh diçka të pasaktë, raportoje te profili i tyre.")}</p></details>
    </section>
  </main>;
}
