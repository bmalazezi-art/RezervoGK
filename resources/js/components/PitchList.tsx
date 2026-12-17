import { t, useLocale } from "../i18n";
import SponsorCard, { type Sponsor } from "./SponsorCard";

/** The pitches of one city, for an organiser who has just looked at its goalkeepers. Nothing is shown until a pitch is listed. */
export default function PitchList({ city, pitches }: { city: string; pitches: Sponsor[] | undefined }) {
  useLocale();
  if (!pitches?.length) return null;
  return <section className="pitch-list" aria-labelledby="pitch-list-heading">
    <h2 id="pitch-list-heading">{t("Fusha në :city", { city })}</h2>
    <p>{t("Pyete fushën direkt në WhatsApp për orën dhe çmimin.")}</p>
    <div className={`pitch-grid has-${pitches.length}`}>{pitches.map(pitch => <SponsorCard key={pitch.id} sponsor={pitch} variant={pitches.length === 3 ? "card" : "row"} />)}</div>
  </section>;
}
