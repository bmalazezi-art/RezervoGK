import { useEffect, useRef, type CSSProperties } from "react";
import { t, useLocale } from "../i18n";
import { Icon } from "./marketplace";
import "../../css/sponsor.css";

export type Sponsor = {
  id: number; advertiser: string; headline: string; body: string | null; cta: string | null;
  logo: string | null; image: string | null; accent: string | null; badge: string | null; place?: string | null; url: string;
  format?: "ad" | "pitch"; price?: string | null; area?: string | null; slot?: string;
};

export const LIME = "#baff29";
const VIEW_MS = 1000;
const reported = new Set<number>();

/** Dark text on light brand colours, white text on dark ones. */
export function readableOn(hex: string): string {
  const value = hex.replace("#", "");
  const [r, g, b] = [0, 2, 4].map(i => parseInt(value.slice(i, i + 2), 16) / 255).map(c => c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4);
  return 0.2126 * r + 0.7152 * g + 0.0722 * b > 0.4 ? "#071a18" : "#ffffff";
}

function reportSeen(id: number, slot: string) {
  if (reported.has(id)) return;
  reported.add(id);
  const xsrf = document.cookie.split("; ").find(cookie => cookie.startsWith("XSRF-TOKEN="))?.slice("XSRF-TOKEN=".length);
  void fetch(`/ads/${id}/seen?slot=${encodeURIComponent(slot)}`, {
    method: "POST", credentials: "same-origin", keepalive: true,
    headers: { Accept: "application/json", "X-XSRF-TOKEN": decodeURIComponent(xsrf ?? "") },
  }).catch(() => reported.delete(id));
}

/** Counts a view the way the ad industry does: at least half of the ad on screen for one second. */
export function useSeen<T extends HTMLElement = HTMLDivElement>(id: number, slot: string) {
  const element = useRef<T>(null);
  useEffect(() => {
    if (!id || !element.current || typeof IntersectionObserver === "undefined") return;
    let timer: number | undefined;
    const observer = new IntersectionObserver(([entry]) => {
      window.clearTimeout(timer);
      if (entry.isIntersecting && entry.intersectionRatio >= 0.5) timer = window.setTimeout(() => { if (!document.hidden) { reportSeen(id, slot); observer.disconnect(); } }, VIEW_MS);
    }, { threshold: [0, 0.5] });
    observer.observe(element.current);
    return () => { window.clearTimeout(timer); observer.disconnect(); };
  }, [id, slot]);
  return element;
}

/**
 * A directly sold sponsor placement. "row" is a horizontal strip for a page section; "card" sits between goalkeeper
 * cards and becomes a full-width row on phones. Always labelled "Sponsorizuar" with the business name, opens in a new
 * tab through /ads/{id}/go (which counts the click) and uses rel="sponsored". An ad with id 0 is a preview: no link, no counting.
 */
export default function SponsorCard({ sponsor, variant }: { sponsor: Sponsor | null | undefined; variant: "row" | "card" }) {
  useLocale();
  const slot = useSeen(sponsor?.id ?? 0, sponsor?.slot ?? "");
  if (!sponsor) return null;
  const accent = /^#[0-9a-f]{6}$/i.test(sponsor.accent ?? "") ? sponsor.accent! : LIME;
  const style = { "--sp-accent": accent, "--sp-on": readableOn(accent) } as CSSProperties;
  const initials = sponsor.advertiser.split(/\s+/).filter(Boolean).map(word => word[0]).join("").slice(0, 2).toUpperCase();
  const pitch = sponsor.format === "pitch";
  const content = <>
    <span className={`sp-media${sponsor.image ? "" : " is-plain"}`}>
      {sponsor.image ? <img src={sponsor.image} alt="" loading="lazy" /> : sponsor.logo ? <img className="sp-plain-logo" src={sponsor.logo} alt="" /> : <b aria-hidden="true">{initials}</b>}
      {sponsor.badge && <span className="sp-badge">{sponsor.badge}</span>}
    </span>
    <span className="sp-body">
      <span className="sp-by"><span className="sp-label">{t("Sponsorizuar")}</span>{sponsor.image && sponsor.logo && <img src={sponsor.logo} alt="" />}{pitch ? sponsor.area && <b><Icon name="pin" size={13} /> {sponsor.area}</b> : <b>{sponsor.advertiser}</b>}</span>
      <strong className="sp-headline">{pitch ? sponsor.advertiser : sponsor.headline}</strong>
      {sponsor.body && <span className="sp-text">{sponsor.body}</span>}
      {pitch && sponsor.price && <span className="sp-price">{sponsor.price}</span>}
      {pitch ? <span className="sp-cta is-whatsapp"><Icon name="whatsapp" size={17} /> WhatsApp</span> : <span className="sp-cta">{sponsor.cta || t("Shiko ofertën")} <Icon name="arrow" size={16} /></span>}
    </span>
  </>;

  return <div ref={slot} className={`sp-slot sp-slot-${variant}${pitch ? " is-pitch" : ""}`}>
    {sponsor.id ? <a className="sp" style={style} href={sponsor.url} target="_blank" rel="sponsored noopener"
      aria-label={`${t("Sponsorizuar")}: ${sponsor.advertiser}. ${pitch ? t("Pyet në WhatsApp") : sponsor.headline}`} onClick={event => event.stopPropagation()}>{content}</a>
      : <div className="sp" style={style}>{content}</div>}
  </div>;
}
