import { t, useLocale } from "../i18n";
import { displayDate } from "../lib/dates";
import type { PublicMatches } from "../types/matches";
import { Icon } from "./marketplace";

/** Completed matches on a public profile. Hidden until there is one, so new goalkeepers do not show a row of zeros. */
export default function MatchHistory({ matches }: { matches?: PublicMatches }) {
  useLocale();
  if (!matches?.recent.length) return null;
  return <section className="match-history" aria-labelledby="match-history-heading">
    <h2 id="match-history-heading">{t("Historiku i ndeshjeve")}</h2>
    <ul>{matches.recent.map(match => <li key={match.id}><Icon name="check" size={16} /><span><strong>{displayDate(match.date)}</strong>{match.city && ` · ${match.city}`}</span></li>)}</ul>
    <small>{t("Ndeshjet i shënon vetë portieri. Gjej portier nuk i verifikon.")}</small>
  </section>;
}
