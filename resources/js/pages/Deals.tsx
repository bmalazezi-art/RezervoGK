import { Head, Link } from "@inertiajs/react";
import { t, useLocale } from "../i18n";
import { AdvertiseStrip, Icon } from "../components/marketplace";
import { DealRows, type Deal } from "../components/DealList";

type Props = { deals: Deal[]; countries: { id: number; name: string }[]; country: number | null };

/** Every running offer, the ones ending soonest first, with a filter for the countries that have offers of their own. */
export default function Deals({ deals, countries, country }: Props) {
  useLocale();
  const chip = (id: number | null, label: string) => <Link key={id ?? "all"} href={id ? `/deals?country=${id}` : "/deals"} preserveScroll
    className={country === id ? "is-on" : ""} aria-current={country === id ? "page" : undefined}>{label}</Link>;

  return <main className="page-main deals-page">
    <Head title={t("Oferta për portierë dhe ekipe")}><meta head-key="description" name="description" content={t("Zbritje për doreza, pajisje dhe fusha nga bizneset që reklamojnë te Gjej Portier.")} /></Head>
    <section className="browse-hero deals-hero">
      <div className="eyebrow"><span /> {t("OFERTA")}</div>
      <h1>{t("Oferta për portierë dhe ekipe")}</h1>
      <p>{t("Zbritje nga dyqanet sportive, fushat dhe akademitë. Të parat janë ato që mbarojnë më shpejt.")}</p>
    </section>
    <section className="section deals-body">
      {countries.length > 0 && <nav className="deals-filter" aria-label={t("Vendi")}>{chip(null, t("Të gjitha vendet"))}{countries.map(item => chip(item.id, t(item.name)))}</nav>}
      <p className="deals-note"><span className="sp-label">{t("Sponsorizuar")}</span> {t("Zbritje nga bizneset që reklamojnë te Gjej Portier.")}</p>
      {deals.length > 0
        ? <DealRows deals={deals} full />
        : <div className="browse-empty deals-empty"><h3>{t("Ende nuk ka oferta këtu.")}</h3><p>{t("Ke dyqan sportiv, fushë ose akademi? Shfaq ofertën tënde këtu.")}</p>
          <div className="browse-empty-actions"><Link className="btn btn-primary" href="/advertise">{t("Reklamo biznesin tënd")} <Icon name="arrow" size={18} /></Link></div></div>}
    </section>
    <AdvertiseStrip />
  </main>;
}
