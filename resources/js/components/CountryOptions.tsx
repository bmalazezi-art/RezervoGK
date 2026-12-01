import { t, useLocale } from "../i18n";
import type { CityOption, CountryOption } from "../types/goalkeeper";

const REGIONS: [NonNullable<CountryOption["region"]>, string][] = [["balkans", "Ballkan"], ["europe", "Evropë"], ["america", "Amerikë"], ["oceania", "Australi"]];

/** Country <option>s grouped as Balkans / Europe / America, in the order the server sends them. */
export function CountryOptions({ countries }: { countries: CountryOption[] }) {
  useLocale();
  return <>{REGIONS.map(([region, label]) => {
    const items = countries.filter(country => (country.region ?? "balkans") === region);
    return items.length ? <optgroup key={region} label={t(label)}>{items.map(country => <option key={country.id} value={country.id}>{t(country.name)}</option>)}</optgroup> : null;
  })}</>;
}

/** With no country chosen, every city is listed under its country, in the same Balkans / Europe / America order. */
export function CityOptionsByCountry({ cities, countries }: { cities: CityOption[]; countries: CountryOption[] }) {
  useLocale();
  const ordered = REGIONS.flatMap(([region]) => countries.filter(country => (country.region ?? "balkans") === region));
  return <>{ordered.map(country => {
    const items = cities.filter(city => String(city.country_id) === String(country.id));
    return items.length ? <optgroup key={country.id} label={t(country.name)}>{items.map(city => <option key={city.id} value={city.id}>{city.name}</option>)}</optgroup> : null;
  })}</>;
}
