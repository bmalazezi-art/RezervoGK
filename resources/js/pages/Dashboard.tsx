import { getLocale, t, ui, useLocale } from "../i18n";
import { StoryCardButton } from "../components/StoryCard";
import { KEEPER_FEET, KEEPER_LEVELS, KEEPER_PLAY_TYPES } from "../lib/keeperDetails";
import "../../css/dashboard-editors.css";
import "../../css/matches.css";
import MatchManager, { MatchActivity } from "../components/MatchManager";
import type { MatchDashboard } from "../types/matches";
import CardEditor from "../components/CardEditor";
import type { CardData, CardRules } from "../types/card";
import ProfilePhotoEditor from "../components/ProfilePhotoEditor";
import type { PriceCurrency } from "../lib/pricing";
import AvailabilityEditor from "../components/AvailabilityEditor";
import { useState, type FormEvent } from "react";
import { router, useForm } from "@inertiajs/react";
import { Button, Icon } from "../components/marketplace";
import { AuthStatus, FieldError } from "../components/KeeperAuthShell";
import ManualPayments from "../components/ManualPayments";
import type { AccessStatus, BankDetails, ManualPayment } from "../types/payments";
import { paymentDate } from "../types/payments";
import { displayDate } from "../lib/dates";
import { displayAvailabilityTime, resolveAvailability } from "../lib/availability";
import type { CalendarDay, CityOption, PublicKeeper } from "../types/goalkeeper";
import { copyTextToClipboard } from "../lib/profileSharing";
import { ExtraCityPicker } from "../components/CityPicker";
import VerificationRequestCard, { type VerificationRequestStatus } from "../components/VerificationRequestCard";

type ChecklistTarget = "profile" | "availability";

/** What a goalkeeper still needs so organisers trust and contact them. */
export function profileChecklist(keeper: PublicKeeper): { label: string; done: boolean; target: ChecklistTarget }[] {
  return [
    { label: "Shto një fotografi", done: Boolean(keeper.photo) && !keeper.photo.includes("keeper-placeholder"), target: "profile" },
    { label: "Shkruaj një përshkrim (të paktën 40 shkronja)", done: (keeper.bio ?? "").trim().length >= 40, target: "profile" },
    { label: "Vendos vitet e përvojës", done: (keeper.experienceYears ?? 0) > 0, target: "profile" },
    { label: "Zgjidh formatet e lojës", done: keeper.formats.length > 0, target: "profile" },
    { label: "Cakto orarin javor", done: keeper.weeklyHours.length > 0, target: "availability" },
  ];
}

type ProfileForm = {
  name: string; city_id: string; extra_city_ids: string[]; price: string; currency: PriceCurrency; phone: string; whatsapp: string; bio: string;
  experience_years: string; languages: string; formats: string[];
  level: string; play_types: string[]; current_club: string; preferred_foot: string; height_cm: string;
};
type TrialStatus = { isEligible: boolean; remainingDays: number; startedAt: string | null; endsAt: string | null; endsAtLabel: string | null; status: "active" | "expired" | "not_started" };
type DashboardProps = { access: (AccessStatus & { freeLaunch?: false }) | { isEligible: boolean; freeLaunch: true; profileStatus: string }; analytics: { totalViews: number; views7Days: number; views30Days: number; whatsappClicks: number; phoneClicks: number }; bankTransfer?: { configured: boolean; bank: BankDetails }; payments?: ManualPayment[]; trial?: TrialStatus; keeper: PublicKeeper; verificationRequest?: VerificationRequestStatus | null; accountEmail: string; canDeleteAccount?: boolean; matches: MatchDashboard; card: CardData; cardRules: CardRules; cities: CityOption[]; cityId: number; extraCityIds?: number[]; formats: string[]; availabilityWindow: CalendarDay[]; extraDates: string[]; extraDateCities?: Record<string, number[]>; offDates: string[]; today: string; maxDate: string };
type DashboardSection = "overview" | "matches" | "card" | "availability" | "profile" | "settings";

export default function Dashboard({ keeper, verificationRequest = null, analytics, accountEmail, canDeleteAccount = true, matches, card, cardRules, cities, cityId, extraCityIds = [], formats, extraDates, extraDateCities = {}, offDates, today, trial = { isEligible: false, remainingDays: 0, startedAt: null, endsAt: null, endsAtLabel: null, status: "not_started" }, access, bankTransfer = { configured: false, bank: { enabled: false, beneficiary: "", bankName: "", account: "", bic: "" } }, payments = [] }: DashboardProps) {
  useLocale();
  const [section, setSection] = useState<DashboardSection>("overview");
  const [shareStatus, setShareStatus] = useState("");
  // Counts taps on Got Booked, so a second tap opens a fresh form even when the matches tab is already open.
  const [bookingTaps, setBookingTaps] = useState(0);
  const gotBooked = () => { setBookingTaps(taps => taps + 1); setSection("matches"); };
  const openSection = (next: DashboardSection) => { setBookingTaps(0); setSection(next); };
  const unconfirmed = matches.items.filter(match => match.status === "upcoming" && match.started && !match.needsReview).length;
  const checklist = profileChecklist(keeper);
  const checklistDone = checklist.filter(item => item.done).length;
  const shareProfile = async () => {
    const url = `${window.location.origin}${keeper.url ?? `/keepers/${keeper.id}`}`;
    if (typeof navigator.share === "function") {
      try { await navigator.share({ title: `${keeper.name} | Gjej portier`, url }); return; } catch { /* closed or unsupported: fall back to copying */ }
    }
    setShareStatus(await copyTextToClipboard(url) ? t("Linku u kopjua.") : url);
  };
  const form = useForm<ProfileForm>({ name: keeper.name, city_id: String(cityId), extra_city_ids: extraCityIds.map(String), price: keeper.priceAmount, currency: keeper.currency, phone: `+${keeper.phone}`, whatsapp: `+${keeper.whatsapp ?? keeper.phone}`, bio: keeper.bio, experience_years: String(keeper.experienceYears), languages: keeper.languages.join(", "), formats: keeper.formats, level: keeper.level ?? "", play_types: keeper.playTypes ?? [], current_club: keeper.currentClub ?? "", preferred_foot: keeper.preferredFoot ?? "", height_cm: keeper.heightCm ? String(keeper.heightCm) : "" });
  const passwordForm = useForm({ current_password: "", password: "", password_confirmation: "" });
  const deletionForm = useForm({ confirmation: false, password: "" });
  const changeCity = (cityId: string) => {
    const before = cities.find(city => String(city.id) === form.data.city_id);
    const after = cities.find(city => String(city.id) === cityId);
    form.setData(data => ({ ...data, city_id: cityId, extra_city_ids: before?.country_id !== after?.country_id ? [] : data.extra_city_ids.filter(id => id !== cityId), ...(before?.country_id !== after?.country_id ? { currency: after?.defaultCurrency ?? "EUR", price: "" } : {}) }));
  };
  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    // An empty list is sent as "" so FormData keeps the field and the server clears the extra cities.
    form.transform(data => ({ ...data, _method: "patch", extra_city_ids: data.extra_city_ids.length ? data.extra_city_ids : "", play_types: data.play_types.length ? data.play_types : "", languages: data.languages.split(",").map(value => value.trim()).filter(Boolean) }));
    form.post(`/keepers/${keeper.id}`, {
      forceFormData: true, preserveScroll: true,
      onSuccess: () => form.setDefaults(),
    });
  };
  const errorFor = (field: string) => Object.entries(form.errors).filter(([key]) => key === field || key.startsWith(`${field}.`)).map(([, value]) => ui(value)).join(" ") || undefined;
  const [passwordSaved, setPasswordSaved] = useState(false);
  const newPassword = passwordForm.data.password;
  const passwordRules = [
    { label: "Të paktën 12 karaktere", ok: newPassword.length >= 12 },
    { label: "Shkronja të mëdha dhe të vogla", ok: /[a-z]/.test(newPassword) && /[A-Z]/.test(newPassword) },
    { label: "Të paktën një numër", ok: /\d/.test(newPassword) },
    { label: "Fjalëkalimet përputhen", ok: newPassword !== "" && newPassword === passwordForm.data.password_confirmation },
  ];
  const updatePassword = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setPasswordSaved(false);
    passwordForm.put("/account/password", {
      preserveScroll: true,
      onSuccess: () => { passwordForm.reset(); setPasswordSaved(true); },
      onError: errors => { if (errors.current_password) passwordForm.reset("current_password"); },
    });
  };
  const openProfile = () => router.visit(keeper.url ?? `/keepers/${keeper.id}`);
  const profileStatus = access.isEligible ? "Aktiv" : "I fshehur";
  const trialTitle = trial.isEligible ? "Prova jote falas është aktive" : trial.status === "expired" ? "Prova falas ka përfunduar" : "Profili nuk është publik";
  const profileEditor = <div className="dashboard-profile-content"><ProfilePhotoEditor keeperId={keeper.id} name={keeper.name} photo={keeper.photo} />
    <form className="panel profile-editor" onSubmit={submit}><div className="panel-head"><div><h2>{t("Profili im")}</h2><span>{t(profileStatus)}</span></div></div><AuthStatus />
      <section className="profile-field-group" aria-labelledby="profile-personal-heading"><div className="profile-field-heading"><h3 id="profile-personal-heading">{t("Të dhënat personale")}</h3><p>{t("Detajet që ekipet përdorin për të të gjetur dhe njohur.")}</p></div><div className="form-grid"><label>{t("Emri i plotë")}<input required value={form.data.name} onChange={e => form.setData("name", e.target.value)} maxLength={120} autoComplete="name" /><FieldError message={errorFor("name")} /></label><label>{t("Qyteti")}<select value={form.data.city_id} onChange={e => changeCity(e.target.value)}>{cities.map(city => <option key={city.id} value={city.id}>{city.name}</option>)}</select><FieldError message={errorFor("city_id")} /></label><ExtraCityPicker cities={cities} countryId={cities.find(city => String(city.id) === form.data.city_id)?.country_id} primaryCityId={form.data.city_id} value={form.data.extra_city_ids} onChange={ids => form.setData("extra_city_ids", ids)} error={errorFor("extra_city_ids")} /></div></section>
      <section className="profile-field-group" aria-labelledby="profile-match-heading"><div className="profile-field-heading"><h3 id="profile-match-heading">{t("Detajet e ndeshjes")}</h3><p>{t("Vendos çmimin, përvojën dhe formatet e preferuara.")}</p></div><div className="form-grid"><label>{t("Çmimi për ndeshje")}<input required type="number" min="0" max="10000" step="0.01" value={form.data.price} onChange={e => form.setData("price", e.target.value)} /><FieldError message={errorFor("price")} /></label><label>{t("Monedha")}<select value={form.data.currency} onChange={e => form.setData(data => ({ ...data, currency: e.target.value as PriceCurrency, price: "" }))}>{(cities.find(city => String(city.id) === form.data.city_id)?.currencies ?? ["EUR"]).map(currency => <option key={currency} value={currency}>{currency}</option>)}</select><small>{t("Pas ndryshimit të vendit ose monedhës, vendos çmimin sërish. Nuk kryhet konvertim.")}</small><FieldError message={errorFor("currency")} /></label><label>{t("Përvoja (vite)")}<input required type="number" min="0" max="100" step="1" value={form.data.experience_years} onChange={event => form.setData("experience_years", event.target.value)} /><FieldError message={errorFor("experience_years")} /></label><div className="format-check"><span>{t("Formatet e preferuara")}</span>{formats.map(code => <label key={code}><input type="checkbox" checked={form.data.formats.includes(code)} onChange={event => form.setData("formats", event.target.checked ? [...form.data.formats, code] : form.data.formats.filter(value => value !== code))} /> {code}</label>)}<FieldError message={errorFor("formats")} /></div></div><label className="full-label">{t("Përshkrimi")}<textarea required value={form.data.bio} onChange={e => form.setData("bio", e.target.value)} maxLength={2000} /><FieldError message={errorFor("bio")} /></label></section>
      <section className="profile-field-group" aria-labelledby="profile-contact-heading"><div className="profile-field-heading"><h3 id="profile-contact-heading">{t("Të dhënat e kontaktit")}</h3><p>{t("Mbaji të përditësuara të dhënat e kontaktit dhe gjuhët.")}</p></div><div className="form-grid"><label>{t("Numri i telefonit")}<input required type="tel" value={form.data.phone} onChange={e => form.setData("phone", e.target.value)} autoComplete="tel" placeholder={cities.find(city => String(city.id) === form.data.city_id)?.phoneExample} /><FieldError message={errorFor("phone")} /></label><label>WhatsApp<input required type="tel" value={form.data.whatsapp} onChange={event => form.setData("whatsapp", event.target.value)} placeholder={cities.find(city => String(city.id) === form.data.city_id)?.phoneExample} /><FieldError message={errorFor("whatsapp")} /></label><label>{t("Gjuhët")}<input required value={form.data.languages} onChange={event => form.setData("languages", event.target.value)} placeholder={t("Shqip, Anglisht")} /><small>{t("Ndaji gjuhët me presje.")}</small><FieldError message={errorFor("languages")} /></label></div></section>
      <section className="profile-field-group keeper-extra-details" aria-labelledby="profile-extra-heading"><div className="profile-field-heading"><h3 id="profile-extra-heading">{t("Detaje shtesë")} <small>{t("Opsionale")}</small></h3><p>{t("Ndihmoji ekipet ta dinë në çfarë niveli luan. Plotëso vetëm atë që do.")}</p></div>
        <div className="form-grid"><label>{t("Niveli")}<select value={form.data.level} onChange={e => form.setData("level", e.target.value)}><option value="">{t("Pa zgjedhur")}</option>{KEEPER_LEVELS.map(([value, name]) => <option key={value} value={value}>{t(name)}</option>)}</select><FieldError message={errorFor("level")} /></label>
          <label>{t("Klubi aktual")}<input value={form.data.current_club} onChange={e => form.setData("current_club", e.target.value)} maxLength={80} placeholder={t("p.sh. KF Drita, ose lëre bosh")} /><FieldError message={errorFor("current_club")} /></label>
          <label>{t("Këmba e preferuar")}<select value={form.data.preferred_foot} onChange={e => form.setData("preferred_foot", e.target.value)}><option value="">{t("Pa zgjedhur")}</option>{KEEPER_FEET.map(([value, name]) => <option key={value} value={value}>{t(name)}</option>)}</select><FieldError message={errorFor("preferred_foot")} /></label>
          <label>{t("Gjatësia (cm)")}<input type="number" inputMode="numeric" min="140" max="220" value={form.data.height_cm} onChange={e => form.setData("height_cm", e.target.value)} placeholder="p.sh. 185" /><FieldError message={errorFor("height_cm")} /></label></div>
        <div className="format-check"><span>{t("Luan edhe në")}</span>{KEEPER_PLAY_TYPES.map(([value, name]) => <label key={value}><input type="checkbox" checked={form.data.play_types.includes(value)} onChange={e => form.setData("play_types", e.target.checked ? [...form.data.play_types, value] : form.data.play_types.filter(item => item !== value))} /> {t(name)}</label>)}<FieldError message={errorFor("play_types")} /></div>
      </section>
      <div className={`profile-savebar${form.isDirty ? " is-dirty" : ""}`} aria-live="polite"><span>{form.processing ? t("Duke ruajtur...") : form.isDirty ? t("Ke ndryshime të paruajtura") : t("Të gjitha ndryshimet u ruajtën")}</span><button type="submit" disabled={form.processing || !form.isDirty}>{form.processing ? t("Duke ruajtur...") : t("Ruaj ndryshimet")}</button></div>
    </form></div>;
  const accountStatus = !access.freeLaunch && <><div className="panel subscription"><span>{t("STATUSI I PROFILIT")}</span><div className="trial-ring"><strong>{trial.remainingDays}</strong><small>{t(trial.remainingDays === 1 ? "DITË E MBETUR" : "DITË TË MBETURA")}</small></div><h3>{t(trialTitle)}</h3><p>{trial.isEligible ? t("Prova 30-ditore përfundon më :date.", { date: paymentDate(trial.endsAt) }) : (access.isEligible ? t("Profili yt është publik falë periudhës së miratuar.") : t("Profili yt është i fshehur nga kërkimi dhe lidhja publike. Mund të hysh dhe ta përditësosh."))}</p><Button variant="outline" onClick={openProfile} disabled={!access.isEligible}>{t("Shiko profilin publik")}</Button></div><div className="panel subscription"><span>{t("ABONIMI BANKAR")}</span><h3>{access.subscriptionStatus === "active" ? t("Abonimi është aktiv") : access.subscriptionStatus === "scheduled" ? t("Periudha e miratuar është planifikuar") : access.subscriptionStatus === "expired" ? t("Abonimi ka përfunduar") : t("Nuk ka abonim aktiv")}</h3><p>{access.subscriptionEndsAtLabel ? t("Qasje e miratuar deri më :date.", { date: paymentDate(access.subscriptionEndsAt) }) : t("Vetëm pagesat e miratuara pas verifikimit në bankë japin qasje.")}</p></div></>;
  const upcomingAvailability = (date: string) => {
    const slot = resolveAvailability(date, keeper.weeklyHours, extraDates, offDates);
    return slot.start && slot.end ? `${displayAvailabilityTime(slot.start)}–${displayAvailabilityTime(slot.end)}` : t("Orari për t'u konfirmuar");
  };
  const sections: { id: DashboardSection; label: string }[] = [
    { id: "overview", label: "Përmbledhja" }, { id: "matches", label: "Ndeshjet" }, { id: "card", label: "Karta ime" }, { id: "availability", label: "Disponueshmëria" },
    { id: "profile", label: "Profili" }, { id: "settings", label: "Cilësimet" },
  ];
  return <main className="page-main dashboard-page"><div className="dash-top section"><div><span>{t("PANELI I PORTIERIT")}</span><h1>{t("Mirëdita,")} {keeper.name.split(" ")[0]}.</h1><p>{t("Menaxho profilin dhe disponueshmërinë nga një vend.")}</p></div><div className="dash-actions"><Button onClick={gotBooked}><Icon name="calendar" size={18} /> {t("U rezervova")}</Button><Button variant="outline" onClick={openProfile} disabled={!access.isEligible}>{t("Shiko profilin publik")}</Button></div></div>
    <nav className="section dashboard-tabs" aria-label={t("Seksionet e panelit")}>{sections.map(item => <button type="button" key={item.id} className={section === item.id ? "active" : ""} aria-current={section === item.id ? "page" : undefined} onClick={() => openSection(item.id)}>{t(item.label)}</button>)}</nav>
    <section className="section dashboard-section">
      {section === "overview" && <div className="dashboard-overview">
        {checklistDone < checklist.length && <div className="panel profile-checklist"><div className="panel-head"><div><h2>{t("Plotëso profilin")}</h2><span>{checklistDone}/{checklist.length}</span></div></div><p>{t("Profilet e plota marrin më shumë kontakte nga organizatorët.")}</p><ul>{checklist.map(item => <li key={item.label} className={item.done ? "done" : ""}><Icon name="check" size={16} /><span>{t(item.label)}</span>{!item.done && <button type="button" className="text-link" onClick={() => setSection(item.target)}>{t("Plotëso")}</button>}</li>)}</ul></div>}
        <div className="panel overview-availability"><div className="panel-head"><div><h2>{t("Disponueshmëria e ardhshme")}</h2><span>{keeper.availabilityDates.length} {t("nga 30 ditë")}</span></div></div><p>{t("Orari yt javor përsëritet automatikisht. Përditëso vetëm ditët që ndryshojnë.")}</p><div className="overview-upcoming-list">{keeper.availabilityDates.slice(0, 5).map(date => <button type="button" className="overview-upcoming-date" key={date} onClick={() => setSection("availability")}><strong>{displayDate(date)}</strong><span>{upcomingAvailability(date)}</span></button>)}</div><button className="text-link" onClick={() => setSection("availability")}>{t("Menaxho disponueshmërinë")} <Icon name="arrow" size={16} /></button></div>
        <div className={`panel overview-matches${unconfirmed > 0 ? " needs-answer" : ""}`}><div className="panel-head"><div><h2>{t("Aktiviteti yt")}</h2></div></div><MatchActivity counts={matches.counts} />{unconfirmed > 0 && <button type="button" className="match-needs-answer" onClick={() => openSection("matches")}>{t("Ke :count ndeshje për të konfirmuar. A u luajtën?", { count: unconfirmed })} <Icon name="arrow" size={16} /></button>}<button type="button" className="text-link" onClick={() => openSection("matches")}>{t("Shiko ndeshjet")} <Icon name="arrow" size={16} /></button></div>
        <VerificationRequestCard keeperId={keeper.id} verified={Boolean(keeper.verifiedByAdmin)} request={verificationRequest} />
        <div className="panel overview-profile"><div className="overview-profile-heading"><span>{t("STATUSI I PROFILIT")}</span><span className={`overview-status-badge${access.isEligible ? " is-active" : ""}`}>{t(profileStatus)}</span></div><h2>{access.freeLaunch ? t("Shërbim plotësisht falas") : t(trialTitle)}</h2><p>{access.freeLaunch ? (access.isEligible ? t("Profili yt qëndron publik pa pagesë, për sa kohë është i publikuar dhe nuk është i pezulluar.") : t("Profili yt nuk është publik. Mund të hysh dhe të përditësosh të dhënat; pagesa nuk kërkohet.")) : t("Shiko si të shohin ekipet dhe mbaji të dhënat e tua të përditësuara.")}</p>{!access.freeLaunch && trial.isEligible && <p className="overview-profile-note">{t("Prova 30-ditore përfundon më :date.", { date: paymentDate(trial.endsAt) })}</p>}<div className="overview-share"><Button variant="outline" onClick={openProfile} disabled={!access.isEligible}>{t("Shiko profilin publik")}</Button><Button onClick={() => void shareProfile()} disabled={!access.isEligible}>{t("Shpërndaje profilin")}</Button></div><StoryCardButton keeper={keeper} disabled={!access.isEligible} />{shareStatus && <p className="overview-profile-note" role="status">{shareStatus}</p>}</div>
        <div className="panel overview-analytics"><div className="panel-head"><div><h2>{t("Statistikat e profilit")}</h2></div></div><div className="analytics-metrics">{[[t("Shikime gjithsej"), analytics.totalViews], [t("7 ditët e fundit"), analytics.views7Days], [t("30 ditët e fundit"), analytics.views30Days], [t("Klikime në WhatsApp"), analytics.whatsappClicks], [t("Klikime në telefon"), analytics.phoneClicks]].map(([label, value]) => <div key={label}><strong>{value}</strong><span>{label}</span></div>)}</div>{analytics.totalViews === 0 && analytics.whatsappClicks === 0 && analytics.phoneClicks === 0 && <p className="analytics-empty">{t("Nuk ka ende aktivitet në profil. Statistikat shfaqen kur vizitorët e shohin profilin ose prekin butonat e kontaktit.")}</p>}</div>
        {accountStatus}
      </div>}
      {section === "matches" && <MatchManager key={bookingTaps} startBooking={bookingTaps > 0} keeperId={keeper.id} currency={keeper.currency} cityId={cityId} matches={matches} cities={cities.filter(city => city.country_id === cities.find(own => own.id === cityId)?.country_id)} />}
      {section === "card" && <CardEditor keeper={keeper} card={card} rules={cardRules} canShare={access.isEligible} />}
      {section === "availability" && <AvailabilityEditor bookings={matches.items.filter(match => match.status !== "cancelled")} keeperId={keeper.id} hours={keeper.weeklyHours} cities={keeper.cities ?? []} extraDates={extraDates} extraDateCities={extraDateCities} offDates={offDates} today={today} />}
      {section === "profile" && profileEditor}
      {section === "settings" && <div className="dashboard-settings"><div className="panel account-settings-card"><div className="panel-head"><div><h2>{t("Llogaria")}</h2></div></div><p className="settings-card-intro">{t("Emaili i hyrjes dhe të dhënat e llogarisë.")}</p><label>{t("Email") }<input type="email" value={accountEmail} readOnly /></label><p className="editor-hint">{t("Emaili përdoret për hyrje dhe rikuperim të llogarisë.")}</p><div className="account-settings-language"><span>{t("Gjuha e ndërfaqes")}</span><strong>{t(({ sq: "Shqip", en: "Anglisht", mk: "Maqedonisht" } as const)[getLocale()])}</strong><small>{t("Ndrysho gjuhën nga kreu i faqes në çdo kohë.")}</small></div></div><form className="panel account-password" onSubmit={updatePassword} noValidate><div className="panel-head"><div><h2>{t("Ndrysho fjalëkalimin")}</h2></div></div><p className="settings-card-intro">{t("Përditëso fjalëkalimin për ta mbajtur llogarinë të sigurt.")}</p>{passwordSaved && <div className="form-banner success" role="status"><Icon name="check" size={18} /><span>{t("Fjalëkalimi u ndryshua me sukses.")}</span></div>}<label className={passwordForm.errors.current_password ? "has-error" : ""}>{t("Fjalëkalimi aktual")}<input type="password" required autoComplete="current-password" aria-invalid={Boolean(passwordForm.errors.current_password)} value={passwordForm.data.current_password} onChange={event => { passwordForm.setData("current_password", event.target.value); passwordForm.clearErrors("current_password"); }} /><FieldError message={passwordForm.errors.current_password} /></label><label className={passwordForm.errors.password ? "has-error" : ""}>{t("Fjalëkalimi i ri")}<input type="password" required autoComplete="new-password" aria-invalid={Boolean(passwordForm.errors.password)} value={passwordForm.data.password} onChange={event => { passwordForm.setData("password", event.target.value); passwordForm.clearErrors("password"); }} /><FieldError message={passwordForm.errors.password} /></label><label>{t("Konfirmo fjalëkalimin e ri")}<input type="password" required autoComplete="new-password" value={passwordForm.data.password_confirmation} onChange={event => passwordForm.setData("password_confirmation", event.target.value)} /></label><div className="password-rules"><strong>{t("Fjalëkalimi i ri duhet të ketë:")}</strong><ul>{passwordRules.map(rule => <li key={rule.label} className={rule.ok ? "ok" : ""}><Icon name="check" size={14} /> {t(rule.label)}</li>)}</ul></div><Button type="submit" disabled={passwordForm.processing || passwordRules.some(rule => !rule.ok) || !passwordForm.data.current_password}>{passwordForm.processing ? t("Duke ruajtur...") : t("Përditëso fjalëkalimin")}</Button></form>{!access.freeLaunch && <ManualPayments payments={payments} bankTransfer={bankTransfer} today={today} />}
        <form className="panel account-delete" aria-labelledby="account-delete-title" onSubmit={event => { event.preventDefault(); if (window.confirm(t("Fshirja është e përhershme. A dëshiron të vazhdosh?"))) deletionForm.delete("/account", { preserveScroll: true, onError: () => deletionForm.reset("password") }); }}>
          <header className="account-delete-heading"><span className="account-delete-icon" aria-hidden="true">!</span><div><span className="account-delete-eyebrow">{t("ZONA E RREZIKUT")}</span><h2 id="account-delete-title">{t("Fshi llogarinë")}</h2><p>{t("Ky veprim është i përhershëm dhe nuk mund të zhbëhet.")}</p></div></header>
          <div className="account-delete-content"><div className="account-delete-summary"><h3>{t("Çfarë ndodh kur fshin llogarinë?")}</h3><p>{t("Profili yt publik dhe të dhënat personale hiqen nga sistemet aktive.")}</p><ul><li>{t("Profili yt nuk do të shfaqet më në kërkim.")}</li><li>{t("Të dhënat e nevojshme financiare dhe të auditimit mund të ruhen në formë të anonimizuar.")}</li><li>{t("Kopjet rezervë mund të përmbajnë përkohësisht të dhëna të fshira.")}</li></ul></div>
            {canDeleteAccount ? <div className="account-delete-action"><label className="account-delete-confirm"><input type="checkbox" checked={deletionForm.data.confirmation} onChange={event => deletionForm.setData("confirmation", event.target.checked)} /><span>{t("E kuptoj që fshirja e llogarisë është e përhershme dhe dua të vazhdoj.")}</span></label><FieldError message={deletionForm.errors.confirmation} /><label className={`account-delete-password${deletionForm.errors.password ? " has-error" : ""}`}>{t("Shkruaj fjalëkalimin për ta konfirmuar")}<input type="password" required autoComplete="current-password" value={deletionForm.data.password} aria-invalid={Boolean(deletionForm.errors.password)} onChange={event => { deletionForm.setData("password", event.target.value); deletionForm.clearErrors("password"); }} /><FieldError message={deletionForm.errors.password} /></label><Button className="account-delete-button" type="submit" disabled={!deletionForm.data.confirmation || !deletionForm.data.password || deletionForm.processing}>{deletionForm.processing ? t("Duke fshirë llogarinë...") : t("Fshi llogarinë time")}</Button></div> : <div className="account-delete-action"><p className="account-delete-protected" role="note">{t("Kjo është llogaria e administratorit kryesor të faqes, prandaj nuk mund të fshihet nga paneli. Kështu faqja nuk mbetet pa administrator.")}</p></div>}
          </div>
        </form></div>}
    </section>
  </main>;
}
