import { router, useForm } from "@inertiajs/react";
import { useEffect, useMemo, useState, type FormEvent, type ReactNode } from "react";
import { t, useLocale } from "../i18n";
import { AuthStatus, FieldError } from "../components/KeeperAuthShell";
import { Icon } from "../components/marketplace";
import { displayDate } from "../lib/dates";
import { copyTextToClipboard } from "../lib/profileSharing";
import SponsorCard from "../components/SponsorCard";
import { DealRows } from "../components/DealList";
import "../../css/admin-dashboard.css";
import "../../css/admin-sponsors.css";

type Placement = "all" | "home" | "browse" | "profile" | "rankings" | "deals";
type Format = "ad" | "pitch";
type Ad = {
  format: Format; priceText: string | null; area: string | null; whatsapp: string | null; slots: { slot: string; impressions: number; clicks: number }[];
  id: number; advertiser: string; headline: string; body: string | null; cta: string | null; linkUrl: string; logo: string | null; image: string | null; accent: string | null; badge: string | null;
  placement: Placement; countryId: number | null; cityId: number | null; country: string | null; city: string | null;
  startsOn: string; endsOn: string | null; isActive: boolean; isRunning: boolean; adminNote: string | null;
  impressions: number; clicks: number; impressions30: number; clicks30: number;
};
type Enquiry = { id: number; business: string; contact: string; city: string | null; placement: Placement | "pitch"; offer: string | null; message: string | null; handled: boolean; createdAt: string };
type Props = { ads: Ad[]; enquiries: Enquiry[]; countries: { id: number; name: string }[]; cities: { id: number; name: string; country_id: number }[]; today: string };
type FormData = { format: Format; price_text: string; area: string; whatsapp: string; advertiser: string; headline: string; body: string; cta: string; link_url: string; placement: Placement; country_id: string; city_id: string; starts_on: string; ends_on: string; is_active: boolean; admin_note: string; logo: File | null; remove_logo: boolean; image: File | null; remove_image: boolean; accent_color: string; badge: string };
type Filter = "all" | "running" | "waiting" | "stopped";

const placements: [Placement, string, string][] = [
  ["all", "Kudo", "Në katër hapësirat më poshtë, pa listën e ofertave."],
  ["home", "Kryefaqja", "Pas kërkimit, para portierëve."],
  ["browse", "Kërkimi dhe qytetet", "Mes portierëve, pas dy të parëve."],
  ["profile", "Profilet e portierëve", "Nën butonat WhatsApp dhe Thirr."],
  ["rankings", "Renditja", "Mbi Top 10-shen."],
  ["deals", "Lista e ofertave", "Rresht me zbritjen dhe ditët e mbetura, në kryefaqe dhe te faqja e ofertave."],
];
const slotNames: Record<string, string> = { home: "Kryefaqja", browse: "Kërkimi dhe qytetet", pitches: "Lista e fushave", profile: "Profilet e portierëve", rankings: "Renditja", deals: "Lista e ofertave" };
const ctr = (clicks: number, views: number) => views > 0 ? `${(clicks / views * 100).toFixed(1)}%` : "–";
/** The last 30 days as text the business can read on WhatsApp or in an email: totals, then each placement. */
function reportText(ad: Ad, today: string): string {
  const from = new Date(`${today}T12:00:00Z`);
  from.setUTCDate(from.getUTCDate() - 29);
  return [
    t("Raporti i reklamës: :business", { business: ad.advertiser }),
    ad.headline,
    t("Periudha: :from – :to (30 ditët e fundit)", { from: displayDate(from.toISOString().slice(0, 10)), to: displayDate(today) }),
    "",
    `${t("Shikime")}: ${ad.impressions30}`,
    `${t("Klikime")}: ${ad.clicks30}`,
    `${t("Norma e klikimeve")}: ${ctr(ad.clicks30, ad.impressions30)}`,
    ...(ad.slots.length ? ["", `${t("Sipas hapësirës")}:`, ...ad.slots.map(row => `• ${t(slotNames[row.slot] ?? "Pa hapësirë")}: ${t(":views shikime, :clicks klikime", { views: row.impressions, clicks: row.clicks })}`)] : []),
    "",
    t("Shikimi numërohet kur së paku gjysma e reklamës ka qenë një sekondë në ekran, një herë në ditë për vizitor, pa robotë."),
    "Gjej Portier · gjejportier.online",
  ].join("\n");
}

const statusOf = (ad: Ad): Exclude<Filter, "all"> => ad.isRunning ? "running" : ad.isActive ? "waiting" : "stopped";
const statusLabel = { running: "Po shfaqet", waiting: "Jashtë datave", stopped: "E ndalur" } as const;

/** A local URL for a picked file, released again when the file changes or the page closes. */
function useFileUrl(file: File | null) {
  const url = useMemo(() => file ? URL.createObjectURL(file) : null, [file]);
  useEffect(() => () => { if (url) URL.revokeObjectURL(url); }, [url]);
  return url;
}

function Thumb({ ad }: { ad: Pick<Ad, "advertiser" | "image" | "logo" | "accent"> }) {
  const src = ad.image ?? ad.logo;
  const initials = ad.advertiser.split(/\s+/).filter(Boolean).map(word => word[0]).join("").slice(0, 2).toUpperCase();
  return <span className={`as-thumb${src ? "" : " is-plain"}${!ad.image && ad.logo ? " is-logo" : ""}`} style={{ "--as-accent": ad.accent ?? "#baff29" } as React.CSSProperties}>{src ? <img src={src} alt="" /> : <b>{initials}</b>}</span>;
}

const Section = ({ n, title, hint, children }: { n: string; title: string; hint?: string; children: ReactNode }) =>
  <section className="as-section"><header><span>{n}</span><div><h3>{title}</h3>{hint && <p>{hint}</p>}</div></header><div className="as-section-body">{children}</div></section>;

export default function AdminSponsors({ ads, enquiries, countries, cities, today }: Props) {
  useLocale();
  const [editing, setEditing] = useState<Ad | null>(null);
  const [filter, setFilter] = useState<Filter>("all");
  const [copied, setCopied] = useState<number | null>(null);
  const copyReport = async (ad: Ad) => { if (await copyTextToClipboard(reportText(ad, today))) { setCopied(ad.id); window.setTimeout(() => setCopied(current => current === ad.id ? null : current), 2500); } };
  const empty: FormData = { format: "ad", price_text: "", area: "", whatsapp: "", advertiser: "", headline: "", body: "", cta: "", link_url: "https://", placement: "all", country_id: "", city_id: "", starts_on: today, ends_on: "", is_active: true, admin_note: "", logo: null, remove_logo: false, image: null, remove_image: false, accent_color: "#baff29", badge: "" };
  const form = useForm<FormData>(empty);
  const openEditor = () => window.requestAnimationFrame(() => document.getElementById("sponsor-editor")?.scrollIntoView({ behavior: "smooth" }));
  const edit = (ad: Ad) => {
    setEditing(ad);
    form.clearErrors();
    form.setData({ format: ad.format, price_text: ad.priceText ?? "", area: ad.area ?? "", whatsapp: ad.whatsapp ?? "", advertiser: ad.advertiser, headline: ad.headline, body: ad.body ?? "", cta: ad.cta ?? "", link_url: ad.linkUrl, placement: ad.placement, country_id: ad.countryId ? String(ad.countryId) : "", city_id: ad.cityId ? String(ad.cityId) : "", starts_on: ad.startsOn, ends_on: ad.endsOn ?? "", is_active: ad.isActive, admin_note: ad.adminNote ?? "", logo: null, remove_logo: false, image: null, remove_image: false, accent_color: ad.accent ?? "#baff29", badge: ad.badge ?? "" });
    openEditor();
  };
  /** Starts a new ad from what the business wrote; the admin still adds the link, the dates and the photo. */
  const fromEnquiry = (item: Enquiry) => {
    setEditing(null);
    form.clearErrors();
    const city = cities.find(option => option.name.toLowerCase() === item.city?.trim().toLowerCase());
    const place = city ? { country_id: String(city.country_id), city_id: String(city.id) } : {};
    form.setData(item.placement === "pitch"
      ? { ...empty, ...place, format: "pitch", advertiser: item.business, body: item.offer ?? "", whatsapp: item.contact.includes("@") ? "" : item.contact, admin_note: item.contact }
      : { ...empty, ...place, advertiser: item.business, headline: item.offer ?? "", placement: item.placement, admin_note: item.contact });
    openEditor();
  };
  const reset = () => { setEditing(null); form.setData(empty); form.clearErrors(); };
  const startNew = () => { reset(); openEditor(); };
  const submit = (event: FormEvent) => {
    event.preventDefault();
    form.transform(data => ({ ...data, is_active: data.is_active ? 1 : 0, remove_logo: data.remove_logo ? 1 : 0, remove_image: data.remove_image ? 1 : 0 }));
    form.post(editing ? `/admin/sponsors/${editing.id}` : "/admin/sponsors", { forceFormData: true, preserveScroll: true, onSuccess: reset });
  };
  const toggle = (ad: Ad) => router.patch(`/admin/sponsors/${ad.id}/toggle`, {}, { preserveScroll: true });
  const remove = (ad: Ad) => { if (window.confirm(t("Ta fshish reklamën dhe statistikat e saj?"))) router.delete(`/admin/sponsors/${ad.id}`, { preserveScroll: true }); };

  const cityOptions = cities.filter(city => String(city.country_id) === form.data.country_id);
  const isPitch = form.data.format === "pitch";
  const newLogo = useFileUrl(form.data.logo);
  const newImage = useFileUrl(form.data.image);
  const logo = newLogo ?? (!form.data.remove_logo ? editing?.logo ?? null : null);
  const image = newImage ?? (!form.data.remove_image ? editing?.image ?? null : null);
  const preview = { format: form.data.format, price: form.data.price_text || null, area: form.data.area || null, id: 0, advertiser: form.data.advertiser || t("Emri i biznesit"), headline: form.data.headline || t("Titulli i reklamës"), body: form.data.body || null, cta: form.data.cta || null, logo, image, accent: form.data.accent_color || null, badge: form.data.badge || null, url: "#" };
  const isDeal = !isPitch && form.data.placement === "deals";
  const daysLeft = form.data.ends_on ? Math.max(0, Math.round((Date.parse(form.data.ends_on) - Date.parse(today)) / 86_400_000)) : null;
  const field = (name: keyof FormData, label: string, input: ReactNode, hint?: string, wide = false) => <label className={`as-field${wide ? " is-wide" : ""}`}><span>{label}</span>{input}{hint && <small>{hint}</small>}<FieldError message={form.errors[name]} /></label>;

  const totals = ads.reduce((sum, ad) => ({ views: sum.views + ad.impressions30, clicks: sum.clicks + ad.clicks30 }), { views: 0, clicks: 0 });
  const counts = { all: ads.length, running: 0, waiting: 0, stopped: 0 };
  ads.forEach(ad => counts[statusOf(ad)]++);
  const shown = filter === "all" ? ads : ads.filter(ad => statusOf(ad) === filter);
  const open = enquiries.filter(item => !item.handled).length;

  return <main className="page-main dashboard-page admin-dashboard admin-sponsors-page">
    <div className="dash-top section as-top">
      <div><span>{t("ADMINISTRIMI")}</span><h1>{t("Reklamat")}</h1><p>{t("Reklama të shitura direkt bizneseve lokale. Çdo reklamë shfaqet me shenjën «Sponsorizuar» dhe emrin e biznesit, pa skripte të jashtme dhe pa ndjekje të vizitorëve.")}</p></div>
      <button type="button" className="btn btn-primary" onClick={startNew}><Icon name="upload" size={17} /> {t("Reklamë e re")}</button>
    </div>

    <section className="section admin-sponsors"><AuthStatus />
      <div className="as-kpis">
        <div><span>{t("Po shfaqen tani")}</span><strong>{counts.running}</strong><small>{t(":count gjithsej", { count: ads.length })}</small></div>
        <div><span>{t("Shfaqje 30 ditë")}</span><strong>{totals.views.toLocaleString()}</strong><small>{t("Vetëm kur u pa vërtet")}</small></div>
        <div><span>{t("Klikime 30 ditë")}</span><strong>{totals.clicks.toLocaleString()}</strong><small>CTR {ctr(totals.clicks, totals.views)}</small></div>
        <div className={open ? "is-alert" : ""}><span>{t("Kërkesa të reja")}</span><strong>{open}</strong><small>{t(":count gjithsej", { count: enquiries.length })}</small></div>
      </div>

      {enquiries.length > 0 && <article className="panel as-panel">
        <div className="as-panel-head"><div><h2>{t("Kërkesat nga bizneset")}</h2><p>{t("Nga formulari te /advertise. Krijo reklamën direkt nga kërkesa.")}</p></div>{open > 0 && <span className="as-pill is-alert">{t(":count të reja", { count: open })}</span>}</div>
        <ul className="as-enquiries">{enquiries.map(item => <li key={item.id} className={item.handled ? "is-handled" : ""}>
          <span className={`as-dot${item.handled ? "" : " is-new"}`} aria-hidden="true" />
          <div className="as-enquiry-main">
            <div className="as-enquiry-top"><strong>{item.business}</strong><time>{displayDate(item.createdAt.slice(0, 10))}</time></div>
            <div className="as-chips"><span><Icon name="phone" size={12} /> {item.contact}</span>{item.city && <span><Icon name="pin" size={12} /> {item.city}</span>}<span>{item.placement === "all" ? t("Nuk e di ende") : item.placement === "pitch" ? t("Lista e fushave") : t(placements.find(([value]) => value === item.placement)?.[1] ?? "")}</span></div>
            {item.offer && <p className="as-quote">{item.offer}</p>}{item.message && <p>{item.message}</p>}
          </div>
          <div className="as-actions">
            <button className="as-btn is-primary" type="button" onClick={() => fromEnquiry(item)}>{t("Krijo reklamë")}</button>
            <button className="as-btn" type="button" onClick={() => router.patch(`/admin/sponsor-enquiries/${item.id}`, {}, { preserveScroll: true })}>{item.handled ? t("Riktheje si të re") : t("U përgjigja")}</button>
            <button className="as-btn is-danger" type="button" aria-label={`${t("Fshi")}: ${item.business}`} onClick={() => { if (window.confirm(t("Ta fshish këtë kërkesë?"))) router.delete(`/admin/sponsor-enquiries/${item.id}`, { preserveScroll: true }); }}>{t("Fshi")}</button>
          </div>
        </li>)}</ul>
      </article>}

      <article className="panel as-panel">
        <div className="as-panel-head"><div><h2>{t("Të gjitha reklamat")}</h2><p>{t("Shfaqje dhe klikime në 30 ditët e fundit, sipas hapësirës.")}</p></div>
          <div className="as-filter" role="group" aria-label={t("Filtro reklamat")}>{(["all", "running", "waiting", "stopped"] as Filter[]).map(value => <button key={value} type="button" aria-pressed={filter === value} onClick={() => setFilter(value)}>{value === "all" ? t("Të gjitha") : t(statusLabel[value])}<b>{counts[value]}</b></button>)}</div>
        </div>
        {ads.length === 0 ? <div className="as-empty"><p>{t("Ende nuk ka reklama.")}</p><button type="button" className="btn btn-primary" onClick={startNew}>{t("Reklamë e re")}</button></div>
          : shown.length === 0 ? <p className="as-empty">{t("Asnjë reklamë me këtë status.")}</p>
          : <ul className="as-ads">{shown.map(ad => {
            const status = statusOf(ad);
            const best = Math.max(1, ...ad.slots.map(row => row.impressions));
            return <li key={ad.id} className={editing?.id === ad.id ? "is-editing" : ""}>
              <div className="as-ad-main">
                <Thumb ad={ad} />
                <div className="as-ad-copy">
                  <div className="as-ad-title"><strong>{ad.advertiser}</strong><span className={`as-status is-${status}`}>{t(statusLabel[status])}</span></div>
                  <p>{ad.format === "pitch" ? [ad.area, ad.priceText].filter(Boolean).join(" · ") || t("Fushë") : ad.headline}</p>
                  <div className="as-chips">
                    <span>{ad.format === "pitch" ? t("Lista e fushave") : t(placements.find(([value]) => value === ad.placement)?.[1] ?? "")}</span>
                    <span><Icon name="pin" size={12} /> {ad.city ?? (ad.country ? t(ad.country) : t("Të gjitha shtetet"))}</span>
                    <span><Icon name="calendar" size={12} /> {displayDate(ad.startsOn)} → {ad.endsOn ? displayDate(ad.endsOn) : t("pa afat")}</span>
                  </div>
                </div>
              </div>
              <dl className="as-ad-stats">
                <div><dt>{t("Shfaqje")}</dt><dd>{ad.impressions30.toLocaleString()}</dd></div>
                <div><dt>{t("Klikime")}</dt><dd>{ad.clicks30.toLocaleString()}</dd></div>
                <div><dt>CTR</dt><dd>{ctr(ad.clicks30, ad.impressions30)}</dd></div>
                <div className="as-ad-total"><dt>{t("Gjithsej")}</dt><dd>{t(":views shfaqje · :clicks klikime", { views: ad.impressions, clicks: ad.clicks })}</dd></div>
              </dl>
              {ad.slots.length > 0 && <ul className="as-slots" aria-label={t("Sipas hapësirës")}>{ad.slots.map(row => <li key={row.slot}><span>{t(slotNames[row.slot] ?? "Pa hapësirë")}</span><i><b style={{ width: `${Math.round(row.impressions / best * 100)}%` }} /></i><small>{row.impressions} / {row.clicks}</small></li>)}</ul>}
              <div className="as-ad-actions">
                <label className="as-switch"><input type="checkbox" role="switch" checked={ad.isActive} onChange={() => toggle(ad)} /><span aria-hidden="true" />{ad.isActive ? t("Aktive") : t("E ndalur")}</label>
                <div className="as-actions">
                  <button className="as-btn" type="button" onClick={() => void copyReport(ad)} aria-live="polite">{copied === ad.id ? t("U kopjua") : t("Kopjo raportin")}</button>
                  <button className="as-btn" type="button" onClick={() => edit(ad)}>{t("Ndrysho")}</button>
                  <button className="as-btn is-danger" type="button" aria-label={`${t("Fshi")}: ${ad.advertiser}`} onClick={() => remove(ad)}>{t("Fshi")}</button>
                </div>
              </div>
            </li>;
          })}</ul>}
      </article>

      <article className="panel as-panel as-editor" id="sponsor-editor">
        <div className="as-panel-head"><div><h2>{editing ? t("Ndrysho reklamën") : t("Reklamë e re")}</h2><p>{editing ? editing.advertiser : t("Plotëso fushat dhe shihe reklamën djathtas para se ta ruash.")}</p></div>{editing && <button className="as-btn" type="button" onClick={reset}>{t("Anulo ndryshimin")}</button>}</div>
        <form className="as-form" onSubmit={submit}>
          <div className="as-form-main">
            <Section n="1" title={t("Çka po shton?")} hint={isPitch ? t("Del te lista e fushave në faqen e qytetit dhe te kërkimi për atë qytet, si dhe te profilet e portierëve të atij qyteti.") : t("Del në hapësirën që zgjedh më poshtë.")}>
              <div className="as-segment" role="radiogroup" aria-label={t("Çka po shton?")}>{([["ad", "Reklamë"], ["pitch", "Fushë"]] as [Format, string][]).map(([value, label]) => <label key={value} className={form.data.format === value ? "is-on" : ""}><input type="radio" name="format" value={value} checked={form.data.format === value} onChange={() => form.setData("format", value)} />{t(label)}</label>)}</div>
            </Section>

            <Section n="2" title={t("Përmbajtja")}>
              <div className="as-grid">
                {field("advertiser", isPitch ? t("Emri i fushës") : t("Biznesi"), <input required maxLength={100} value={form.data.advertiser} onChange={e => form.setData("advertiser", e.target.value)} placeholder={isPitch ? t("Emri i fushës") : t("Emri i biznesit")} />, isPitch ? undefined : t("Shfaqet si «Sponsorizuar · …»."))}
                {isPitch ? field("whatsapp", t("WhatsApp i fushës"), <input required type="tel" maxLength={25} value={form.data.whatsapp} onChange={e => form.setData("whatsapp", e.target.value)} placeholder="+383 44 123 456" />, t("Organizatori i shkruan direkt fushës, me një mesazh të gatshëm.")) : field("link_url", t("Linku"), <input required type="url" maxLength={500} value={form.data.link_url} onChange={e => form.setData("link_url", e.target.value)} placeholder="https://instagram.com/…" />, t("Faqja, Instagram-i ose WhatsApp-i i biznesit."))}
                {isPitch ? field("price_text", t("Çmimi (opsional)"), <input maxLength={40} value={form.data.price_text} onChange={e => form.setData("price_text", e.target.value)} placeholder={t("nga 25 € në orë")} />, t("Ashtu si e thotë pronari.")) : field("headline", t("Titulli"), <input required maxLength={80} value={form.data.headline} onChange={e => form.setData("headline", e.target.value)} placeholder={t("-10% për portierët me kodin GJEJPORTIER")} />, `${form.data.headline.length}/80`)}
                {isPitch ? field("area", t("Lagjja ose rruga (opsionale)"), <input maxLength={80} value={form.data.area} onChange={e => form.setData("area", e.target.value)} placeholder="Ortakoll" />) : field("cta", t("Teksti i butonit"), <input maxLength={30} value={form.data.cta} onChange={e => form.setData("cta", e.target.value)} placeholder={t("Shiko ofertën")} />)}
                {field("body", t("Përshkrimi (opsional)"), <textarea maxLength={160} rows={2} value={form.data.body} onChange={e => form.setData("body", e.target.value)} placeholder={isPitch ? t("5v5 dhe 6v6, e mbuluar, me parking") : t("Doreza, atlete dhe topa futsali në qendër të Prizrenit.")} />, `${form.data.body.length}/160`, true)}
              </div>
            </Section>

            <Section n="3" title={t("Hapësira dhe synimi")} hint={isPitch ? undefined : t("Kur zgjedh qytetin, reklama del vetëm kur dikush shikon atë qytet.")}>
              {!isPitch && <fieldset className="as-places"><legend>{t("Ku shfaqet")}</legend>{placements.map(([value, label, where]) => <label key={value} className={form.data.placement === value ? "is-on" : ""}><input type="radio" name="placement" value={value} checked={form.data.placement === value} onChange={() => form.setData("placement", value)} /><strong>{t(label)}</strong><small>{t(where)}</small></label>)}<FieldError message={form.errors.placement} /></fieldset>}
              <div className="as-grid">
                {field("country_id", t("Shteti"), <select required={isPitch} value={form.data.country_id} onChange={e => form.setData(data => ({ ...data, country_id: e.target.value, city_id: "" }))}><option value="">{isPitch ? t("Zgjidh shtetin") : t("Të gjitha shtetet")}</option>{countries.map(c => <option key={c.id} value={c.id}>{t(c.name)}</option>)}</select>)}
                {field("city_id", t("Qyteti"), <select required={isPitch} value={form.data.city_id} disabled={!form.data.country_id} onChange={e => form.setData("city_id", e.target.value)}><option value="">{isPitch ? t("Zgjidh qytetin") : t("Të gjitha qytetet")}</option>{cityOptions.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}</select>)}
              </div>
            </Section>

            <Section n="4" title={t("Afati dhe statusi")} hint={t("Pas kësaj date reklama hiqet vetë.")}>
              <div className="as-grid">
                {field("starts_on", t("Fillon më"), <input required type="date" value={form.data.starts_on} onChange={e => form.setData("starts_on", e.target.value)} />)}
                {field("ends_on", t("Mbaron më (opsional)"), <input type="date" min={form.data.starts_on} value={form.data.ends_on} onChange={e => form.setData("ends_on", e.target.value)} />)}
                <label className="as-switch is-wide"><input type="checkbox" role="switch" checked={form.data.is_active} onChange={e => form.setData("is_active", e.target.checked)} /><span aria-hidden="true" />{form.data.is_active ? t("Aktive") : t("E ndalur")}<small>{t("Një reklamë aktive shfaqet vetëm brenda datave.")}</small></label>
              </div>
            </Section>

            <Section n="5" title={t("Pamja")}>
              <div className="as-grid">
                <div className="as-upload">
                  {field("image", t("Fotografia kryesore (rekomandohet)"), <input type="file" accept="image/jpeg,image/png" onChange={e => form.setData(data => ({ ...data, image: e.target.files?.[0] ?? null, remove_image: false }))} />, t("Produkti, salla ose oferta. Horizontale, p.sh. 1200 × 800."))}
                  {image ? <figure className="is-wide-image"><img src={image} alt="" /><figcaption>{newImage ? t("E re, ruhet kur ta ruash reklamën") : t("Aktuale")}</figcaption></figure> : <div className="as-upload-empty">{t("Pa fotografi")}</div>}
                  {editing?.image && <label className="as-check"><input type="checkbox" checked={form.data.remove_image} onChange={e => form.setData("remove_image", e.target.checked)} /> {t("Hiqe fotografinë")}</label>}
                </div>
                <div className="as-upload">
                  {field("logo", t("Logoja (opsionale)"), <input type="file" accept="image/jpeg,image/png" onChange={e => form.setData(data => ({ ...data, logo: e.target.files?.[0] ?? null, remove_logo: false }))} />, t("JPG ose PNG. Zvogëlohet automatikisht."))}
                  {logo ? <figure className="is-logo"><img src={logo} alt="" /><figcaption>{newLogo ? t("E re, ruhet kur ta ruash reklamën") : t("Aktuale")}</figcaption></figure> : <div className="as-upload-empty is-logo">{t("Pa logo")}</div>}
                  {editing?.logo && <label className="as-check"><input type="checkbox" checked={form.data.remove_logo} onChange={e => form.setData("remove_logo", e.target.checked)} /> {t("Hiqe logon")}</label>}
                </div>
                {field("accent_color", t("Ngjyra e markës"), <span className="as-color"><input type="color" aria-label={t("Ngjyra e markës")} value={form.data.accent_color || "#baff29"} onChange={e => form.setData("accent_color", e.target.value)} /><input maxLength={7} value={form.data.accent_color} onChange={e => form.setData("accent_color", e.target.value)} /></span>, t("Përdoret për butonin dhe etiketën e ofertës."))}
                {!isPitch && field("badge", isDeal ? t("Zbritja") : t("Etiketa e ofertës (opsionale)"), <input maxLength={16} required={isDeal} value={form.data.badge} onChange={e => form.setData("badge", e.target.value)} placeholder={isDeal ? "-15%" : "-10%"} />, isDeal ? t("Del e madhe në rresht, p.sh. «-15%» ose «2 për 1». Data e mbarimit tregon ditët e mbetura.") : t("Del mbi foto, p.sh. «-10%», «E RE», «FALAS»."))}
              </div>
            </Section>

            <Section n="6" title={t("Shënim për ty (nuk shfaqet publikisht)")}>
              <div className="as-grid">{field("admin_note", t("Shënim"), <input maxLength={500} value={form.data.admin_note} onChange={e => form.setData("admin_note", e.target.value)} placeholder={t("P.sh. 50 € / muaj, paguar me 1 dhjetor, kontakt: Arben")} />, undefined, true)}</div>
            </Section>

            <div className="as-submit"><button className="btn btn-primary" type="submit" disabled={form.processing}>{form.processing ? t("Duke ruajtur...") : editing ? t("Ruaj ndryshimet") : t("Shto reklamën")}</button>{editing && <button className="as-btn" type="button" onClick={reset}>{t("Anulo ndryshimin")}</button>}</div>
          </div>

          <aside className="as-preview" aria-label={t("Parapamje")}>
            <p className="as-preview-title">{t("Parapamje")}</p>
            {isDeal ? <>
              <div><small>{t("Në telefon")}</small><div className="as-preview-phone"><DealRows deals={[{ ...preview, badge: form.data.badge || "-15%", daysLeft }]} full /></div></div>
              <div className="as-preview-wide"><small>{t("Në kompjuter")}</small><DealRows deals={[{ ...preview, badge: form.data.badge || "-15%", daysLeft }]} full /></div>
            </> : <>
              <div><small>{t("Në telefon, kudo")}</small><div className="as-preview-phone"><SponsorCard sponsor={preview} variant="row" /></div></div>
              {!isPitch && <div><small>{t("Kërkimi, në kompjuter")}</small><div className="as-preview-card"><SponsorCard sponsor={preview} variant="card" /></div></div>}
              <div className="as-preview-wide"><small>{t("Kryefaqja, profilet dhe renditja, në kompjuter")}</small><SponsorCard sponsor={preview} variant="row" /></div>
            </>}
          </aside>
        </form>
      </article>

      <p className="admin-system-note">{t("Një shfaqje numërohet kur gjysma e reklamës ka qenë një sekondë në ekran. Shfaqjet dhe klikimet numërohen një herë në ditë për vizitor, pa robotë dhe pa administratorë, dhe ruhen vetëm si numra ditorë. Këto numra mund t'ia dërgosh biznesit si raport mujor.")}</p>
    </section>
  </main>;
}
