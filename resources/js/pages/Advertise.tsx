import { Head, useForm } from "@inertiajs/react";
import { useEffect, useState, type FormEvent, type KeyboardEvent, type ReactNode } from "react";
import { t, useLocale } from "../i18n";
import { Icon } from "../components/marketplace";
import { FieldError } from "../components/KeeperAuthShell";
import SponsorCard, { type Sponsor } from "../components/SponsorCard";
import { DealRows, type Deal } from "../components/DealList";
import "../../css/advertise.css";

type Spot = "home" | "browse" | "profile" | "rankings" | "deals" | "pitch";
type Props = { facts: { keepers: number; cities: number; countries: number }; shareTitle: string; shareDescription: string };

/** The six places the backend can show a sponsor (SponsorAd::PLACEMENTS, plus the pitch list for format "pitch"). */
const spots: { id: Spot; name: string; where: string; why: string; reach: string; tag: "city" | "all" | "pitch" }[] = [
  { id: "home", name: "Kryefaqja", where: "Menjëherë pas kërkimit, para portierëve.", why: "E sheh kushdo që hyn në kryefaqe, nga çdo shtet. I përshtatshëm për një markë ose ofertë të madhe.", reach: "Del për të gjithë vizitorët, pa ndarje sipas qytetit.", tag: "all" },
  { id: "browse", name: "Kërkimi dhe qytetet", where: "Mes portierëve, pas dy profileve të para.", why: "Vizitori po kërkon portier në një qytet të caktuar. I përshtatshëm për fusha dhe biznese lokale.", reach: "Mund të dalë vetëm për qytetin tënd.", tag: "city" },
  { id: "profile", name: "Profilet e portierëve", where: "Nën butonat WhatsApp dhe Thirr.", why: "Vizitori po vendos për ndeshjen. I përshtatshëm për doreza, pajisje dhe fusha në qytetin e portierit.", reach: "Mund të dalë vetëm për qytetin tënd.", tag: "city" },
  { id: "rankings", name: "Renditja", where: "Mbi Top 10-shen.", why: "Këtu kthehen portierët për ta parë vendin e tyre. I përshtatshëm për dyqane sportive dhe akademi.", reach: "Me qytet të zgjedhur, del vetëm kur dikush e filtron renditjen për atë qytet.", tag: "city" },
  { id: "deals", name: "Lista e ofertave", where: "Në kryefaqe, nën portierët, dhe te faqja «Oferta».", why: "Zbritja është titulli dhe ditët e mbetura japin arsye për të klikuar tani. I përshtatshëm për dyqane sportive dhe oferta me afat.", reach: "Del për të gjithë vizitorët. Te faqja «Oferta» mund të filtrohet sipas shtetit.", tag: "all" },
  { id: "pitch", name: "Lista e fushave", where: "Nën portierët e qytetit tënd.", why: "Organizatori e gjeti portierin, tash i duhet fusha. Të shkruan direkt në WhatsApp.", reach: "Vetëm për fushat: del në qytetin e fushës, me buton WhatsApp.", tag: "pitch" },
];
const tags = { city: ["pin", "Synim sipas qytetit"], all: ["users", "Të gjithë vizitorët"], pitch: ["whatsapp", "Vetëm për fushat"] } as const;

/** Three usual starting points. Each is only a combination of the placements above; the price comes in the offer. */
const packs: { spot: Spot; name: string; forWho: string; items: string[]; target: string }[] = [
  { spot: "browse", name: "Lokal", forWho: "Për fusha, dyqane dhe akademi në një qytet.", items: ["Kërkimi dhe faqja e qytetit", "Profilet e portierëve të qytetit", "Lista e fushave, nëse ke fushë"], target: "Një qytet" },
  { spot: "deals", name: "Ofertë me afat", forWho: "Për dyqane që kanë një zbritje për një kohë të caktuar.", items: ["Lista e ofertave në kryefaqe", "Faqja «Oferta»", "Ditët e mbetura, në të kuqe në fund"], target: "Një shtet ose të gjitha" },
  { spot: "home", name: "Markë", forWho: "Për marka që duan t'i shohë kushdo që hyn në faqe.", items: ["Kryefaqja", "Renditja", "Kërkimi dhe profilet në gjithë shtetin"], target: "Një shtet ose të gjitha" },
];

/** What a business gets back. Every line describes how SponsorAds counts today. */
const measures: [string, string, string][] = [
  ["search", "Shikime të vërteta", "Numërohen kur së paku gjysma e reklamës ka qenë një sekondë në ekran. Një herë në ditë për vizitor, pa robotë."],
  ["arrow", "Klikime", "Çdo hyrje nga reklama te faqja, Instagram-i ose WhatsApp-i yt."],
  ["filter", "Sipas hapësirës", "E sheh cila hapësirë sjell më shumë, që ta zgjedhësh më mirë herën tjetër."],
  ["shield", "Pa ndjekje", "Pa cookies reklamimi dhe pa skripte të jashtme. Çdo reklamë ka shenjën «Sponsorizuar»."],
];

/* ---------- The site as a visitor sees it, small, so the ad can be shown in its real place ---------- */

const MockHeader = () => <div className="mk-header"><img src="/brand/gjej-portier-logo-on-dark.svg" alt="" /><i /></div>;

function MockKeeper({ name, today }: { name: string; today?: boolean }) {
  return <div className="mk-keeper">
    <span className="mk-photo"><svg viewBox="0 0 40 40"><circle cx="20" cy="15" r="7" /><path d="M6 40c1-9 7-14 14-14s13 5 14 14Z" /></svg><em>{today ? t("I lirë sot") : t("I lirë nesër")}</em></span>
    <strong>{name}</strong>
    <small><Icon name="pin" size={11} /> Prizren</small>
    <b>10 €</b>
  </div>;
}

/** Outlines the sponsor so a business sees at once which part of the page is theirs. */
/** An offers row made from the example ad: the discount up front and two days left, so the red countdown shows. */
const exampleDeal = (sponsor: Sponsor): Deal => ({ ...sponsor, id: 0, logo: null, image: null, badge: sponsor.badge || "-15%", daysLeft: 2 });

const Mark = ({ children }: { children: ReactNode }) => <div className="mk-ad"><span>{t("Reklama jote")}</span>{children}</div>;

function MockScreen({ spot, sponsor }: { spot: Spot; sponsor: Sponsor }) {
  const ad = <Mark><SponsorCard sponsor={sponsor} variant="row" /></Mark>;
  return <div className="mk-screen" aria-hidden="true">
    <MockHeader />
    {spot === "home" && <>
      <div className="mk-hero"><b>{t("Gjej portierin.")}</b><b className="is-lime">{t("Luaj ndeshjen.")}</b><div className="mk-search"><span><Icon name="pin" size={12} /> Prizren</span><span><Icon name="calendar" size={12} /> {t("Sot")}</span><i><Icon name="search" size={13} /></i></div></div>
      <div className="mk-pad">{ad}<p className="mk-heading">{t("Portierët e lirë")}</p><div className="mk-keepers"><MockKeeper name="Arben K." today /><MockKeeper name="Dren M." today /></div></div>
    </>}
    {spot === "browse" && <div className="mk-pad">
      <div className="mk-filter"><span><Icon name="pin" size={12} /> Prizren</span><span><Icon name="calendar" size={12} /> {t("Sot")}</span></div>
      <p className="mk-heading">{t(":count portierë", { count: 4 })}</p>
      <div className="mk-keepers"><MockKeeper name="Arben K." today /><MockKeeper name="Dren M." today /></div>
      {ad}
      <div className="mk-keepers"><MockKeeper name="Ilir B." /><MockKeeper name="Valon S." /></div>
    </div>}
    {spot === "profile" && <div className="mk-pad">
      <div className="mk-profile"><span className="mk-photo is-round"><svg viewBox="0 0 40 40"><circle cx="20" cy="15" r="7" /><path d="M6 40c1-9 7-14 14-14s13 5 14 14Z" /></svg></span><div><strong>Arben K.</strong><small><Icon name="pin" size={11} /> Prizren · 10 €</small><em>{t("I lirë sot")}</em></div></div>
      <div className="mk-contact"><b className="is-wa"><Icon name="whatsapp" size={13} /> WhatsApp</b><b><Icon name="phone" size={13} /> {t("Thirr")}</b></div>
      {ad}
      <i className="mk-line" /><i className="mk-line is-short" />
    </div>}
    {spot === "rankings" && <div className="mk-pad">
      <p className="mk-title">{t("Renditja")}</p>
      <div className="mk-tabs"><span className="is-on">{t("Top 10")}</span><span>Prizren</span></div>
      {ad}
      {["Arben K.", "Dren M.", "Ilir B."].map((name, i) => <div className="mk-rank" key={name}><b>{i + 1}</b><span className="mk-photo is-round"><svg viewBox="0 0 40 40"><circle cx="20" cy="15" r="7" /><path d="M6 40c1-9 7-14 14-14s13 5 14 14Z" /></svg></span><strong>{name}</strong><small>{98 - i * 7}</small></div>)}
    </div>}
    {spot === "deals" && <div className="mk-pad">
      <p className="mk-title">{t("Oferta për portierë dhe ekipe")}</p>
      <Mark><DealRows deals={[{ ...exampleDeal(sponsor), advertiser: t("Dyqani yt"), headline: t("Doreza portieri") }]} /></Mark>
      <DealRows deals={[
        { ...exampleDeal(sponsor), advertiser: t("Akademi portierësh"), headline: t("Stërvitja e parë falas"), badge: t("FALAS"), daysLeft: 9, accent: "#2f6fed" },
        { ...exampleDeal(sponsor), advertiser: t("Fushë futsali"), headline: t("Termin i dytë me gjysmë çmimi"), badge: "-50%", daysLeft: null, accent: "#e8590c" },
      ]} />
    </div>}
    {spot === "pitch" && <div className="mk-pad">
      <div className="mk-keepers"><MockKeeper name="Arben K." today /><MockKeeper name="Dren M." today /></div>
      <p className="mk-title">{t("Fusha në :city", { city: "Prizren" })}</p>
      <p className="mk-sub">{t("Pyete fushën direkt në WhatsApp për orën dhe çmimin.")}</p>
      {ad}
    </div>}
  </div>;
}

function Phone({ spot, sponsor, label }: { spot: Spot; sponsor: Sponsor; label: string }) {
  return <div className="mk-phone" role="img" aria-label={label}><MockScreen spot={spot} sponsor={sponsor} /></div>;
}

export default function Advertise({ facts, shareTitle, shareDescription }: Props) {
  useLocale();
  const [sent, setSent] = useState(false);
  const [active, setActive] = useState<Spot>("home");
  // Phones: once the hero is gone, keep "Ask for an offer" in reach until the form itself is on screen.
  const [bar, setBar] = useState(false);
  useEffect(() => {
    const check = () => {
      const hero = document.querySelector(".adv-hero")?.getBoundingClientRect();
      const enquiry = document.getElementById("kerko-oferte")?.getBoundingClientRect();
      setBar(!!hero && !!enquiry && hero.bottom < 0 && enquiry.top > window.innerHeight);
    };
    check();
    window.addEventListener("scroll", check, { passive: true });
    window.addEventListener("resize", check);
    return () => { window.removeEventListener("scroll", check); window.removeEventListener("resize", check); };
  }, []);
  const form = useForm({ business: "", contact: "", city: "", placement: "browse", offer: "", message: "", consent: false, website: "" });
  const example: Sponsor = { id: 0, advertiser: t("Fusha jote"), headline: t("Fushë e lirë sonte në orën 20:00"), body: t("Fushë e mbuluar 5v5 dhe 6v6, me parking dhe dhoma zhveshjeje."), cta: t("Rezervo fushën"), logo: null, image: "/brand/ad-example.jpg", accent: "#baff29", badge: "-10%", url: "#" };
  const examplePitch: Sponsor = { ...example, format: "pitch", area: t("Lagjja jote"), body: t("5v5 dhe 6v6, e mbuluar, me parking"), price: t("nga 25 € në orë"), badge: null };
  const isPitch = form.data.placement === "pitch";
  const own: Sponsor = { ...example, advertiser: form.data.business.trim() || t("Biznesi yt"), headline: form.data.offer.trim() || t("Oferta jote del këtu"), body: null, cta: t("Shiko ofertën"), image: null, badge: null };
  const ownPitch: Sponsor = { ...examplePitch, advertiser: form.data.business.trim() || t("Fusha jote"), body: form.data.offer.trim() || examplePitch.body, image: null };
  const startWith = (id: Spot) => { form.setData("placement", id); document.getElementById("kerko-oferte")?.scrollIntoView({ behavior: "smooth" }); };
  type Field = keyof typeof form.data;
  const edit = (key: Field, value: string | boolean) => { form.setData(data => ({ ...data, [key]: value })); if (form.errors[key]) form.clearErrors(key); };
  const submit = (event: FormEvent) => {
    event.preventDefault();
    form.post("/advertise", { preserveScroll: true, preserveState: true, onSuccess: () => { form.reset(); setSent(true); } });
  };
  const spot = spots.find(item => item.id === active) ?? spots[0];
  const [spotIcon, spotTag] = tags[spot.tag];
  // Arrow keys move between the placement tabs, as in any tab list.
  const onTabKey = (event: KeyboardEvent<HTMLButtonElement>, index: number) => {
    const step = event.key === "ArrowRight" ? 1 : event.key === "ArrowLeft" ? -1 : 0;
    if (!step) return;
    event.preventDefault();
    const next = spots[(index + step + spots.length) % spots.length].id;
    setActive(next);
    document.getElementById(`adv-tab-${next}`)?.focus();
  };
  // Only real numbers, and none that would read as "0".
  const shown = ([["keepers", "portierë me profil publik"], ["cities", "qytete ku mund të dalësh"], ["countries", "shtete"]] as const).filter(([key]) => facts[key] > 0);

  return <main className="page-main advertise-page">
    <Head title={shareTitle}><meta head-key="description" name="description" content={shareDescription} /></Head>

    <section className="adv-hero"><div className="section adv-hero-inner">
      <div className="adv-hero-copy">
        <p className="adv-eyebrow is-dark"><i />{t("Reklamo në Gjej Portier")}</p>
        <h1>{t("Biznesi yt, aty ku organizohet futbolli.")}</h1>
        <p className="adv-lead">{t("Portierët, ekipet dhe organizatorët hyjnë këtu kur u duhet diçka për ndeshjen e radhës. Shfaqe fushën, dyqanin ose akademinë tënde në qytetin tënd, dhe shiko çdo shikim dhe klikim.")}</p>
        <div className="adv-actions"><a className="btn btn-primary" href="#kerko-oferte">{t("Kërko ofertë")} <Icon name="arrow" size={18} /></a><a className="adv-ghost" href="#hapesirat">{t("Shiko hapësirat")}</a></div>
        <div className="adv-hero-sample mk-ad" role="img" aria-label={t("Shembull: reklama te :place", { place: t("Kryefaqja") })}><span>{t("Reklama jote")}</span><SponsorCard sponsor={example} variant="row" /></div>
        <dl className="adv-facts">
          {shown.map(([key, label]) => <div key={key}><dt>{t(label)}</dt><dd>{facts[key]}</dd></div>)}
          <div><dt>{t("hapësira reklamimi")}</dt><dd>{spots.length}</dd></div>
        </dl>
      </div>
      <div className="adv-hero-visual">
        <Phone spot="home" sponsor={example} label={t("Shembull: reklama te :place", { place: t("Kryefaqja") })} />
        <div className="adv-float is-views" aria-hidden="true"><Icon name="search" size={15} /><span>{t("Shfaqje dhe klikime")}</span><b>{t("çdo ditë")}</b></div>
        <div className="adv-float is-city" aria-hidden="true"><Icon name="pin" size={15} /><span>{t("Synim sipas qytetit")}</span></div>
      </div>
    </div></section>

    <section className="adv-places" id="hapesirat" aria-labelledby="adv-places-heading"><div className="section">
      <div className="adv-head"><p className="adv-eyebrow"><i />{t("Hapësirat")}</p><h2 id="adv-places-heading">{t("Gjashtë hapësira, brenda faqes")}</h2><p>{t("Reklama del si pjesë e faqes, me shenjën «Sponsorizuar». Asgjë nuk hapet mbi ekran dhe asgjë nuk e mbulon kërkimin.")}</p></div>
      <div className="adv-tabs" role="tablist" aria-label={t("Hapësirat")}>
        {spots.map((item, index) => <button key={item.id} type="button" role="tab" id={`adv-tab-${item.id}`} aria-selected={active === item.id} aria-controls="adv-place-panel" tabIndex={active === item.id ? 0 : -1}
          onClick={() => setActive(item.id)} onKeyDown={event => onTabKey(event, index)}><span>{String(index + 1).padStart(2, "0")}</span>{t(item.name)}</button>)}
      </div>
      <div className={`adv-explorer is-${active}`} role="tabpanel" id="adv-place-panel" aria-labelledby={`adv-tab-${active}`}>
        <div className="adv-explorer-view"><Phone spot={active} sponsor={active === "pitch" ? examplePitch : example} label={t("Shembull: reklama te :place", { place: t(spot.name) })} /></div>
        <div className="adv-explorer-info">
          <span className={`adv-tag is-${spot.tag}`}><Icon name={spotIcon} size={13} /> {t(spotTag)}</span>
          <h3>{t(spot.name)}</h3>
          <dl>
            <div><dt>{t("Ku shfaqet")}</dt><dd>{t(spot.where)}</dd></div>
            <div><dt>{t("Qëllimi")}</dt><dd>{t(spot.why)}</dd></div>
            <div><dt>{t("Dukshmëria")}</dt><dd>{t(spot.reach)}</dd></div>
          </dl>
          <button type="button" className="btn btn-dark" onClick={() => startWith(spot.id)}>{t("Kërko këtë hapësirë")} <Icon name="arrow" size={17} /></button>
        </div>
      </div>
    </div></section>

    <section className="section adv-block" aria-labelledby="adv-packs-heading">
      <div className="adv-head"><p className="adv-eyebrow"><i />{t("Paketat")}</p><h2 id="adv-packs-heading">{t("Tri mënyra për të filluar")}</h2><p>{t("Zgjidh njërën për të filluar. Çmimin e merr në ofertë, sipas qytetit dhe kohëzgjatjes.")}</p></div>
      <div className="adv-packs">{packs.map(pack => <article key={pack.spot} className="adv-pack">
        <h3>{t(pack.name)}</h3>
        <p>{t(pack.forWho)}</p>
        <ul>{pack.items.map(item => <li key={item}><Icon name="check" size={15} /> {t(item)}</li>)}</ul>
        <dl><div><dt>{t("Synimi")}</dt><dd>{t(pack.target)}</dd></div><div><dt>{t("Çmimi")}</dt><dd>{t("Në ofertë")}</dd></div></dl>
        <button type="button" className="btn btn-outline" onClick={() => startWith(pack.spot)}>{t("Kërko ofertë")} <Icon name="arrow" size={17} /></button>
      </article>)}</div>
    </section>

    <section className="adv-report" aria-labelledby="adv-report-heading"><div className="section adv-report-inner">
      <div>
        <p className="adv-eyebrow is-dark"><i />{t("Matja")}</p>
        <h2 id="adv-report-heading">{t("E di saktë çka të solli reklama.")}</h2>
        <ul className="adv-measures">{measures.map(([icon, title, text]) => <li key={title}><span className="adv-icon"><Icon name={icon} size={18} /></span><div><h3>{t(title)}</h3><p>{t(text)}</p></div></li>)}</ul>
      </div>
      <figure className="adv-report-card" aria-label={t("Shembull: si duket raporti")}>
        <figcaption><span>{t("Shembull: si duket raporti")}</span><b>{t("Raporti mujor")}</b></figcaption>
        <div className="adv-report-head"><span>{t("Hapësira")}</span><span>{t("Shikime")}</span><span>{t("Klikime")}</span></div>
        {[["Kryefaqja", 92, 64], ["Kërkimi dhe qytetet", 70, 88], ["Profilet e portierëve", 46, 52], ["Lista e ofertave", 58, 40]].map(([name, views, clicks]) =>
          <div className="adv-report-row" key={name}><span>{t(String(name))}</span><i><b style={{ width: `${views}%` }} /></i><i className="is-clicks"><b style={{ width: `${clicks}%` }} /></i></div>)}
      </figure>
    </div></section>

    <section className="section adv-block adv-questions" aria-labelledby="ad-questions-heading">
      <div className="adv-head"><p className="adv-eyebrow"><i />{t("Pyetje")}</p><h2 id="ad-questions-heading">{t("Pyetje për reklamimin")}</h2></div>
      <div>
        <details><summary>{t("Sa kushton?")}</summary><p>{t("Varet nga hapësira, qyteti dhe sa kohë qëndron reklama. Çmimin e merr para se të vendosësh.")}</p></details>
        <details><summary>{t("A mund të dalë vetëm në qytetin tim?")}</summary><p>{t("Po. Te kërkimi dhe faqet e qyteteve, reklama del kur dikush shikon qytetin tënd. Te profilet, del te portierët e atij qyteti. Kryefaqja është e njëjtë për të gjithë.")}</p></details>
        <details><summary>{t("Si numërohen shfaqjet?")}</summary><p>{t("Vetëm kur së paku gjysma e reklamës ka qenë një sekondë në ekran, dhe më së shumti një herë në ditë për vizitor. Robotët nuk numërohen.")}</p></details>
        <details><summary>{t("Çka duhet të përgatis?")}</summary><p>{t("Titullin deri në 80 shkronja, një fotografi horizontale 1200 × 800 px, logon në JPG ose PNG dhe linkun e faqes, Instagram-it ose WhatsApp-it.")}</p></details>
        <details><summary>{t("Po nëse nuk kam fotografi?")}</summary><p>{t("Reklama del edhe pa të, me logon ose inicialet e biznesit. Një fotografi e fushës ose e produktit bie më shumë në sy.")}</p></details>
        <details><summary>{t("A merrni të dhëna për vizitorët?")}</summary><p>{t("Jo. Reklamat nuk përdorin skripte të jashtme dhe nuk e ndjekin askënd. Ti merr vetëm numrin e shfaqjeve dhe klikimeve.")}</p></details>
      </div>
    </section>

    <section className="adv-enquiry" id="kerko-oferte" aria-labelledby="ad-enquiry-heading"><div className="section adv-enquiry-inner">
      <div className="adv-enquiry-copy">
        <p className="adv-eyebrow"><i />{t("Kërko ofertë")}</p>
        <h2 id="ad-enquiry-heading">{t("Na trego çka don të reklamosh.")}</h2>
        <p>{t("Nuk paguan asgjë dhe nuk të obligon. Të përgjigjemi me hapësirën, datat dhe çmimin.")}</p>
        <ol className="adv-flow">
          <li><span>1</span><div><h3>{t("Dërgo kërkesën")}</h3><p>{t("Na trego për biznesin dhe çka don të arrish me reklamën.")}</p></div></li>
          <li><span>2</span><div><h3>{t("Merr ofertën")}</h3><p>{t("Hapësira, datat dhe çmimi, para se të vendosësh.")}</p></div></li>
          <li><span>3</span><div><h3>{t("Reklama del")}</h3><p>{t("Na dërgon logon, fotografinë dhe linkun. Shikimet dhe klikimet i merr sa të jetë aktive.")}</p></div></li>
        </ol>
        <p className="adv-direct">{t("Preferon email?")} <a href="mailto:gjejportier@gmail.com">gjejportier@gmail.com</a></p>
      </div>
      <div className="adv-form-card">
        {sent ? <div className="ad-thanks" role="status"><span className="adv-icon"><Icon name="check" size={22} /></span><h3>{t("E morëm kërkesën.")}</h3><p>{t("Të shkruajmë në kontaktin që na dhe. Nëse harrove diçka, na shkruaj në")} <a href="mailto:gjejportier@gmail.com">gjejportier@gmail.com</a>.</p><button type="button" className="btn btn-outline" onClick={() => setSent(false)}>{t("Dërgo një kërkesë tjetër")}</button></div>
          : <form onSubmit={submit} noValidate>
            <h3>{t("Kërko ofertë")}</h3>
            <div className="ad-fields">
              <label>{t("Emri i biznesit")}<input id="ad-business" value={form.data.business} onChange={event => edit("business", event.target.value)} maxLength={100} autoComplete="organization" required /><FieldError message={form.errors.business} /></label>
              <label>{t("Email ose WhatsApp")}<input value={form.data.contact} onChange={event => edit("contact", event.target.value)} maxLength={120} autoComplete="email" required /><FieldError message={form.errors.contact} /></label>
              <fieldset className="is-wide adv-choice"><legend>{t("Hapësira")}</legend><div>{[...spots.map(item => [item.id, item.name]), ["all", "Nuk e di ende"]].map(([id, name]) => <label key={id} className={form.data.placement === id ? "is-on" : ""}><input type="radio" name="placement" value={id} checked={form.data.placement === id} onChange={() => form.setData("placement", id)} />{t(name)}</label>)}</div><FieldError message={form.errors.placement} /></fieldset>
              <label>{t("Qyteti (opsional)")}<input value={form.data.city} onChange={event => edit("city", event.target.value)} maxLength={80} autoComplete="address-level2" /><FieldError message={form.errors.city} /></label>
              <label>{t("Oferta në një fjali (opsionale)")}<input value={form.data.offer} onChange={event => edit("offer", event.target.value)} maxLength={80} placeholder={t("p.sh. 10% zbritje për rezervimin e parë")} /><FieldError message={form.errors.offer} /></label>
              <div className="is-wide ad-preview" aria-live="polite">
                <p><span><i />{t("Parapamje e drejtpërdrejtë")}</span><small>{t("Ndryshon kur shkruan")}</small></p>
                {form.data.placement === "deals" ? <DealRows deals={[{ ...exampleDeal(own), headline: own.headline }]} /> : <SponsorCard sponsor={isPitch ? ownPitch : own} variant="row" />}
                <small>{t("Fotografinë, logon dhe ngjyrën i shtojmë kur t'i dërgosh.")}</small>
              </div>
              <label className="is-wide">{t("Diçka tjetër (opsionale)")}<textarea rows={3} value={form.data.message} onChange={event => edit("message", event.target.value)} maxLength={600} placeholder={t("p.sh. kur dëshiron të fillosh dhe për sa kohë")} /><FieldError message={form.errors.message} /></label>
              <input className="country-interest-trap" tabIndex={-1} autoComplete="off" aria-hidden="true" value={form.data.website} onChange={event => edit("website", event.target.value)} />
            </div>
            <label className="ad-consent"><input type="checkbox" checked={form.data.consent} onChange={event => edit("consent", event.target.checked)} /><span>{t("Pranoj që Gjej portier ta ruajë këtë kontakt vetëm për t'iu përgjigjur kërkesës sime për reklamim. Mund të kërkoj fshirjen në çdo kohë.")}<FieldError message={form.errors.consent} /></span></label>
            <button type="submit" className="btn btn-primary adv-submit" disabled={form.processing}>{form.processing ? t("Duke dërguar...") : t("Dërgo kërkesën")}</button>
          </form>}
      </div>
    </div></section>
    <div className={bar ? "adv-sticky is-on" : "adv-sticky"} aria-hidden={!bar}><a className="btn btn-primary" href="#kerko-oferte" tabIndex={bar ? 0 : -1}>{t("Kërko ofertë")} <Icon name="arrow" size={18} /></a></div>
  </main>;
}
