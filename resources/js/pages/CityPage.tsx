import { Head, Link } from "@inertiajs/react";
import { t, useLocale } from "../i18n";
import { Fragment } from "react";
import { AdvertiseStrip, Icon, KeeperCard } from "../components/marketplace";
import SponsorCard, { type Sponsor } from "../components/SponsorCard";
import PitchList from "../components/PitchList";
import { openKeeper } from "../navigation";
import type { PublicKeeper } from "../types/goalkeeper";

type CityLink = { id: number; name: string; slug: string };
type CityPageProps = {
  city: CityLink & { country: string; countryId: number };
  keepers: PublicKeeper[];
  total: number;
  nearby: CityLink[];
  shareTitle: string;
  shareDescription: string;
  sponsor?: Sponsor | null;
  pitches?: Sponsor[];
};

/** "Portierë në Prishtinë": the goalkeepers who play in one city, for people who search for their city. */
export default function CityPage({ city, keepers, total, nearby, shareTitle, shareDescription, sponsor, pitches }: CityPageProps) {
  useLocale();
  const browseUrl = `/browse?country_id=${city.countryId}&city_id=${city.id}`;
  return <main className="page-main city-page">
    <Head title={shareTitle}><meta head-key="description" name="description" content={shareDescription} /></Head>
    <section className="browse-hero city-hero">
      <div className="eyebrow"><span /> {t("PORTIERË")} · {city.country.toLocaleUpperCase()}</div>
      <h1>{t("Portierë në :city", { city: city.name })}</h1>
      <p>{t("Gjej portier për ndeshjen tënde në :city. Shiko profilet, çmimin dhe ditët e lira, pastaj kontakto direkt në WhatsApp. Falas, pa llogari.", { city: city.name })}</p>
      <div className="city-hero-actions">
        <Link className="btn btn-dark" href={browseUrl}>{t("Kërko sipas datës")} <Icon name="arrow" size={18} /></Link>
        <Link className="btn btn-outline" href="/register">{t("Je portier në :city? Regjistrohu falas", { city: city.name })}</Link>
      </div>
    </section>

    <section className="section city-keepers">
      <h2>{total === 1 ? t("1 portier në :city", { city: city.name }) : t(":count portierë në :city", { count: total, city: city.name })}</h2>
      {keepers.length > 0
        ? <div className="keeper-grid browse-grid">{keepers.map((keeper, index) => <Fragment key={keeper.id}><KeeperCard keeper={keeper} onOpen={() => openKeeper(keeper)} />{index === Math.min(1, keepers.length - 1) && <SponsorCard sponsor={sponsor} variant="card" />}</Fragment>)}</div>
        : <div className="city-empty"><span aria-hidden="true">🧤</span><h3>{t("Ende s'ka portierë në :city.", { city: city.name })}</h3><p>{t("Bëhu i pari: ekipet që kërkojnë portier këtu do të të gjejnë ty.")}</p><Link className="btn btn-dark" href="/register">{t("Bëhu portier")}</Link></div>}
      {keepers.length === 0 && sponsor && <div className="sponsor-tail"><SponsorCard sponsor={sponsor} variant="row" /></div>}
      {total > keepers.length && <p className="city-more"><Link className="text-link" href={browseUrl}>{t("Shiko të gjithë :count portierët", { count: total })} →</Link></p>}
      <PitchList city={city.name} pitches={pitches} />
    </section>

    {nearby.length > 0 && <section className="section city-links" aria-labelledby="city-links-heading">
      <h2 id="city-links-heading">{t("Qytete të tjera në :country", { country: city.country })}</h2>
      <div className="city-chips">{nearby.map(other => <Link key={other.id} href={`/portiere/${other.slug}`}>{other.name}</Link>)}</div>
      <Link className="text-link" href="/portiere">{t("Të gjitha qytetet")} →</Link>
    </section>}
    <AdvertiseStrip />
  </main>;
}
