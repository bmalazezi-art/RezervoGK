import { Link } from "@inertiajs/react";
import type { CSSProperties } from "react";
import { t, useLocale } from "../i18n";
import { Icon } from "./marketplace";
import { LIME, readableOn, useSeen, type Sponsor } from "./SponsorCard";
import "../../css/deals.css";

/** A sponsor ad booked for the offers list: the offer tag is the headline, the end date becomes a countdown. */
export type Deal = Sponsor & { daysLeft: number | null };

/** "Ends today", "1 day left", "5 days left". Three days or fewer is shown in red, to give a reason to look now. */
export function daysLeftLabel(days: number): string {
  return days <= 0 ? t("Mbaron sot") : days === 1 ? t("Edhe 1 ditë") : t("Edhe :count ditë", { count: days });
}

/**
 * One offer: logo · discount · business · time left · ›. Opens the business in a new tab through /ads/{id}/go, which
 * counts the click; a view is counted once the row has really been on screen. An offer with id 0 is a preview.
 */
export function DealRow({ deal, full = false }: { deal: Deal; full?: boolean }) {
  useLocale();
  const seen = useSeen<HTMLLIElement>(deal.id, deal.slot ?? "deals");
  const accent = /^#[0-9a-f]{6}$/i.test(deal.accent ?? "") ? deal.accent! : LIME;
  const style = { "--deal-accent": accent, "--deal-on": readableOn(accent) } as CSSProperties;
  const initials = deal.advertiser.split(/\s+/).filter(Boolean).map(word => word[0]).join("").slice(0, 2).toUpperCase();
  const urgent = deal.daysLeft !== null && deal.daysLeft <= 3;
  const content = <>
    <span className={`deal-logo${deal.logo ? "" : " is-plain"}`}>{deal.logo ? <img src={deal.logo} alt="" loading="lazy" /> : <b aria-hidden="true">{initials}</b>}</span>
    <span className="deal-main">
      <strong className="deal-badge">{deal.badge}</strong>
      <span className="deal-name"><b>{deal.advertiser}</b>{deal.place && <small><Icon name="pin" size={12} /> {deal.place}</small>}</span>
      <span className="deal-headline">{deal.headline}</span>
      {full && deal.body && <span className="deal-text">{deal.body}</span>}
    </span>
    <span className="deal-side">
      {deal.daysLeft !== null && <span className={`deal-time${urgent ? " is-urgent" : ""}`}><Icon name="clock" size={13} /> {daysLeftLabel(deal.daysLeft)}</span>}
      <span className="deal-go" aria-hidden="true"><Icon name="arrow" size={17} /></span>
    </span>
  </>;

  return <li ref={seen} style={style}>
    {deal.id ? <a className="deal" href={deal.url} target="_blank" rel="sponsored noopener"
      aria-label={`${t("Sponsorizuar")}: ${deal.advertiser}, ${deal.badge}. ${deal.headline}${deal.daysLeft !== null ? `. ${daysLeftLabel(deal.daysLeft)}` : ""}`}>{content}</a>
      : <div className="deal">{content}</div>}
  </li>;
}

export function DealRows({ deals, full = false }: { deals: Deal[]; full?: boolean }) {
  return <ul className={`deals${full ? " is-full" : ""}`}>{deals.map(deal => <DealRow key={deal.id} deal={deal} full={full} />)}</ul>;
}

/** The offers on the home page: the first five, and a link to all of them. Nothing at all while there are none. */
export default function DealList({ deals, total }: { deals: Deal[]; total: number }) {
  useLocale();
  if (deals.length === 0) return null;
  return <section className="section deals-home" aria-labelledby="deals-heading">
    <div className="section-head deals-head">
      <div><div className="eyebrow"><span /> {t("OFERTA")}</div><h2 id="deals-heading">{t("Oferta për portierë dhe ekipe")}</h2></div>
      <Link className="text-link" href="/deals">{t("Shiko të gjitha")} ({total}) <Icon name="arrow" size={18} /></Link>
    </div>
    <p className="deals-note"><span className="sp-label">{t("Sponsorizuar")}</span> {t("Zbritje nga bizneset që reklamojnë te Gjej Portier.")}</p>
    <DealRows deals={deals} />
  </section>;
}
