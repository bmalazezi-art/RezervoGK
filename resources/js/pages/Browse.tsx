import { t, useLocale } from "../i18n";
import { defaultPriceLimit, formatPrice, priceCurrencies, type PriceCurrency } from "../lib/pricing";
import { Fragment, useEffect, useState } from "react";
import { router } from "@inertiajs/react";
import { Button, Icon, SearchBar, KeeperCard, AdvertiseStrip } from "../components/marketplace";
import type { BrowseFilters, CityOption, CountryOption, PublicKeeper } from "../types/goalkeeper";
import { openKeeper } from "../navigation";
import SponsorCard, { type Sponsor } from "../components/SponsorCard";
import PitchList from "../components/PitchList";
import { CountryInterest } from "../components/CountryInterest";

type BrowseProps = {
  keepers: PublicKeeper[];
  cities: CityOption[];
  countries: CountryOption[];
  formats: string[];
  filters: BrowseFilters;
  today: string;
  maxDate: string;
  priceLimits?: Partial<Record<PriceCurrency, number>>;
  pagination?: { page: number; lastPage: number; total: number; perPage: number };
  sponsors?: Sponsor[];
  pitches?: Sponsor[];
};

export default function Browse({ keepers, cities, countries, formats, filters, today, maxDate, priceLimits, pagination, sponsors = [], pitches = [] }: BrowseProps) {
  useLocale();
  const priceLimit = (currency: PriceCurrency) => priceLimits?.[currency] ?? defaultPriceLimit(currency);
  const [draft, setDraft] = useState(filters);
  const [priceInput, setPriceInput] = useState(String(filters.max_price ?? ""));
  const [searchCountry, setSearchCountry] = useState(filters.country_id);
  const [searchCity, setSearchCity] = useState(filters.city_id);
  const [searchDate, setSearchDate] = useState(filters.date);
  const [mobileFiltersOpen, setMobileFiltersOpen] = useState(false);
  useEffect(() => { setPriceInput(String(filters.max_price ?? "")); setDraft(filters); setSearchCountry(filters.country_id); setSearchCity(filters.city_id); setSearchDate(filters.date); }, [filters]);

  // A price limit only means something within one currency, so it is not sent while every currency is shown.
  const query = (next: BrowseFilters) => Object.fromEntries(Object.entries(next).filter(([key, value]) => value !== "" && value !== null && (key !== "max_price" || next.currency !== "")));
  const commit = (next: BrowseFilters) => router.get("/browse", query(next), {
    preserveState: true, preserveScroll: true, replace: true,
  });
  const total = pagination?.total ?? keepers.length;
  const lastPage = pagination?.lastPage ?? 1;
  const currentPage = pagination?.page ?? 1;
  const goToPage = (page: number) => router.get("/browse", { ...query(filters), ...(page > 1 ? { page } : {}) }, {
    preserveState: true, onSuccess: () => document.querySelector(".results")?.scrollIntoView({ behavior: "smooth", block: "start" }),
  });
  const apply = (changes: Partial<BrowseFilters>) => {
    const next = { ...draft, ...changes };
    setDraft(next);
    setPriceInput(String(next.max_price ?? ""));
    if (!mobileFiltersOpen) commit(next);
  };
  const scopePrice = (cityId: string, countryId = "") => {
    const scope = countries.find(country => String(country.id) === countryId) ?? cities.find(city => String(city.id) === cityId);
    if (!scope) return { currency: "" as const, max_price: null };
    return { currency: scope.defaultCurrency, max_price: priceLimit(scope.defaultCurrency) };
  };
  const reset = () => { setSearchCountry(""); setSearchCity(""); apply({ city_id: "", country_id: "", format: "", max_price: null, currency: "", date: "", verified: "" }); };
  const selectedCity = cities.find(city => String(city.id) === filters.city_id);
  const selectedCountry = countries.find(country => String(country.id) === filters.country_id);

  const filterFields = <>
    <div className="filter-title"><h3>{t("Filtrat")}</h3><button onClick={reset}>{t("Pastro")}</button></div>
    <div className="filter-group"><span>{t("Formati i lojës")}</span><div className="chips">{["", ...formats].map(format => <button className={draft.format === format ? "selected" : ""} onClick={() => apply({ format })} key={format}>{format || t("Të gjitha")}</button>)}</div></div>
    <label>{t("Monedha e çmimit")}<select value={draft.currency} onChange={e => { const currency = e.target.value as PriceCurrency | ""; apply(currency ? { currency, max_price: priceLimit(currency) } : { currency, max_price: null }); }}>{!selectedCountry && !selectedCity && <option value="">{t("Të gjitha monedhat")}</option>}{(selectedCountry?.currencies ?? selectedCity?.currencies ?? priceCurrencies).map(currency => <option key={currency} value={currency}>{currency}</option>)}</select></label>
    {draft.currency !== "" && draft.max_price !== null ? (() => { const currency = draft.currency; const maxPrice = draft.max_price; return <label className="range-label"><span>{t("Çmimi maksimal")} <strong>{formatPrice(String(maxPrice), currency)}</strong></span><input type="range" min="0" max={Math.max(priceLimit(currency), maxPrice)} step="0.01" value={maxPrice} onChange={e => apply({ max_price: Number(e.target.value) })} /><input aria-label={t("Çmimi maksimal në :currency", { currency: currency })} type="number" min="0" max="1000000" step="0.01" value={priceInput} onChange={e => setPriceInput(e.target.value)} onBlur={e => { if (e.target.value && e.target.validity.valid) apply({ max_price: Number(e.target.value) }); else setPriceInput(String(maxPrice)); }} onKeyDown={e => { if (e.key === "Enter" && e.currentTarget.value && e.currentTarget.reportValidity()) apply({ max_price: Number(e.currentTarget.value) }); }} /><small>{t("Krahasohen vetëm çmimet në")} {currency}{t(". Pa konvertim valutor.")}</small></label>; })() : <p className="filter-hint"><small>{t("Zgjidh një monedhë ose një shtet për të filtruar sipas çmimit.")}</small></p>}
    <label className="toggle-row"><span><strong>{t("I lirë sot")}</strong><small>{t("Shfaq vetëm të disponueshmit")}</small></span><input type="checkbox" checked={draft.date === today} onChange={event => apply({ date: event.target.checked ? today : "" })} /><i style={{ background: draft.date === today ? "var(--green)" : undefined, transform: draft.date === today ? "rotate(180deg)" : undefined }} /></label>
    <label className="toggle-row"><span><strong>{t("Vetëm të verifikuarit")}</strong><small>{t("Portierë me shenjën ✓ të kontrolluar nga Gjej Portier")}</small></span><input type="checkbox" checked={draft.verified === "1"} onChange={event => apply({ verified: event.target.checked ? "1" : "" })} /><i style={{ background: draft.verified === "1" ? "var(--green)" : undefined, transform: draft.verified === "1" ? "rotate(180deg)" : undefined }} /></label>
  </>;

  return <main className="page-main">
    <section className="browse-hero"><div className="eyebrow"><span /> {t("GJEJ PORTIER")}</div><h1>{t("Gjej portierin e duhur për ndeshjen tënde.")}</h1><p>{t("Shfleto profilet dhe datat e publikuara nga portierët pranë teje.")}</p><SearchBar cities={cities} countries={countries} countryId={searchCountry} onCountryChange={id => { setSearchCountry(id); setSearchCity(""); }} cityId={searchCity} onCityChange={setSearchCity} date={searchDate} onDateChange={setSearchDate} minDate={today} maxDate={maxDate} onSearch={() => apply({ city_id: searchCity, country_id: searchCountry, date: searchDate, ...scopePrice(searchCity, searchCountry) })} /></section>
    <section className="browse-layout section">
      <aside className="filters">{filterFields}</aside>
      <div className="results"><div className="results-head"><div><strong>{total} {total === 1 ? t("portier") : t("portierë")}</strong><span>{selectedCity ? t("pranë :city", { city: selectedCity.name }) : (selectedCountry ? t(selectedCountry.name) : t("Të gjitha qytetet"))}</span></div><button className="mobile-filter" aria-expanded={mobileFiltersOpen} onClick={() => setMobileFiltersOpen(value => !value)}><Icon name="filter" /> {t("Filtrat")}</button><select disabled aria-label={t("Renditja e portierëve")}><option>{t("Sipas listës")}</option></select></div>
        {mobileFiltersOpen && <div className="mobile-filter-dropdown"><div className="filters">{filterFields}</div><div className="mobile-filter-actions"><Button variant="outline" onClick={() => { setDraft(filters); setPriceInput(String(filters.max_price)); setMobileFiltersOpen(false); }}>{t("Mbyll")}</Button><Button onClick={() => { setMobileFiltersOpen(false); commit(draft); }}>{t("Apliko filtrat")}</Button></div></div>}
        <div className="keeper-grid browse-grid">{keepers.map((keeper, index) => <Fragment key={keeper.id}><KeeperCard keeper={keeper} requestedDate={filters.date || undefined} onOpen={() => openKeeper(keeper, filters.date)} />{index === Math.min(1, keepers.length - 1) && <SponsorCard sponsor={sponsors[0]} variant="card" />}</Fragment>)}{total === 0 && <div className="browse-empty" role="status"><h3>{t("Nuk u gjet asnjë portier me këta filtra.")}</h3><p>{t("Provo një zonë më të gjerë ose hiq disa filtra.")}</p><div className="browse-empty-actions">{selectedCity && <button type="button" className="btn btn-primary" onClick={() => { setSearchCity(""); apply({ city_id: "", country_id: String(selectedCity.country_id) }); }}>{t("Shiko gjithë :country", { country: t(countries.find(country => country.id === selectedCity.country_id)?.name ?? "") })}</button>}<button type="button" className="btn btn-outline" onClick={reset}>{t("Pastro filtrat")}</button></div><p className="browse-empty-invite">{t("Njeh një portier? Dërgoja linkun")} <a href="/register">gjejportier.online/register</a></p></div>}</div>
        {/* A long list gets a second business at its end, unless the pitches of the city follow it; an empty one still shows the first. */}
        {(keepers.length === 0 || (keepers.length >= 6 && pitches.length === 0)) && <div className="sponsor-tail"><SponsorCard sponsor={sponsors[keepers.length === 0 ? 0 : 1]} variant="row" /></div>}
        {lastPage > 1 && <nav className="pagination" aria-label={t("Faqet e rezultateve")}><button type="button" className="btn btn-outline" disabled={currentPage <= 1} onClick={() => goToPage(currentPage - 1)}>{t("← Para")}</button><span>{t("Faqja :page nga :last", { page: currentPage, last: lastPage })}</span><button type="button" className="btn btn-outline" disabled={currentPage >= lastPage} onClick={() => goToPage(currentPage + 1)}>{t("Pas →")}</button></nav>}
        {selectedCity && <PitchList city={selectedCity.name} pitches={pitches} />}
      </div>
    </section>
    <CountryInterest />
    <AdvertiseStrip />
  </main>;
}
