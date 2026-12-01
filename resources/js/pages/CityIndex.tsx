import { Head, Link } from "@inertiajs/react";
import { t, useLocale } from "../i18n";

type CityGroup = { country: string; region: "balkans" | "europe" | "america" | "oceania"; cities: { id: number; name: string; slug: string; keepers: number }[] };

const REGIONS: [CityGroup["region"], string][] = [["balkans", "Ballkan"], ["europe", "Evropë"], ["america", "Amerikë"], ["oceania", "Australi"]];

/** Every open city, grouped by region and country, each linking to its own page. */
export default function CityIndex({ countries, shareTitle, shareDescription }: { countries: CityGroup[]; shareTitle: string; shareDescription: string }) {
  useLocale();
  return <main className="page-main city-page">
    <Head title={shareTitle}><meta head-key="description" name="description" content={shareDescription} /></Head>
    <section className="browse-hero city-hero">
      <div className="eyebrow"><span /> {t("GJEJ PORTIER")}</div>
      <h1>{t("Portierë sipas qytetit")}</h1>
      <p>{t("Zgjidh qytetin ku luan dhe shiko portierët që janë aty.")}</p>
    </section>
    {REGIONS.map(([region, label]) => {
      const groups = countries.filter(group => group.region === region);
      return groups.length > 0 && <section key={region} className="section city-links city-region">
        <h2>{t(label)}</h2>
        {groups.map(group => <div key={group.country} className="city-country"><h3>{group.country}</h3>
          <div className="city-chips">{group.cities.map(city => <Link key={city.id} href={`/portiere/${city.slug}`}>{city.name}{city.keepers > 0 && <b>{city.keepers}</b>}</Link>)}</div>
        </div>)}
      </section>;
    })}
  </main>;
}
