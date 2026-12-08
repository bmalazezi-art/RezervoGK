import { router, useForm } from "@inertiajs/react";
import { useEffect, useRef, useState, type FormEvent } from "react";
import { t, ui, useLocale } from "../i18n";
import { displayDate, weekdayShort } from "../lib/dates";
import type { CityOption } from "../types/goalkeeper";
import type { MatchDashboard, MatchStatus, OwnMatch } from "../types/matches";
import { FieldError } from "./KeeperAuthShell";
import { Button, Icon } from "./marketplace";

const statusLabels: Record<MatchStatus, string> = { upcoming: "E ardhshme", completed: "E përfunduar", cancelled: "E anuluar" };

/** Upcoming, completed and cancelled totals; on the overview and above the match list. */
export function MatchActivity({ counts }: { counts: MatchDashboard["counts"] }) {
  useLocale();
  return <div className="match-activity">
    <div><strong>{counts.upcoming}</strong><span>{t("Të ardhshme")}</span></div>
    <div><strong>{counts.completed}</strong><span>{t("Të përfunduara")}</span></div>
    <div><strong>{counts.cancelled}</strong><span>{t("Të anuluara")}</span></div>
  </div>;
}

type Editing = { match: OwnMatch | null };
type Props = { keeperId: number; currency: string; cities: CityOption[]; cityId: number; matches: MatchDashboard; startBooking?: boolean };

/** Full hours from 12:00 to 23:00, the same list the server accepts. */
const times = Array.from({ length: 12 }, (_, index) => `${index + 12}:00`);

/** Day, time and city are enough; pitch, price and notes are optional and folded away. */
function MatchForm({ keeperId, currency, cities, cityId, matches, editing, onClose }: Omit<Props, "startBooking"> & { editing: Editing; onClose: () => void }) {
  useLocale();
  const { match } = editing;
  const days = [[matches.today, t("Sot")], [matches.tomorrow, t("Nesër")]];
  const pastMatch = match !== null && !days.some(([date]) => date === match.date);
  const heading = useRef<HTMLHeadingElement>(null);
  const form = useForm({
    played_on: match?.date ?? matches.today, starts_at: match?.time ?? "20:00",
    city_id: String(match?.cityId ?? cityId), venue: match?.venue ?? "", price: match?.price ?? "", notes: match?.notes ?? "",
  });
  useEffect(() => { heading.current?.focus({ preventScroll: true }); heading.current?.scrollIntoView({ block: "center" }); }, []);
  const submit = (event: FormEvent) => {
    event.preventDefault();
    const options = { preserveScroll: true, onSuccess: onClose };
    if (match) form.put(`/keepers/${keeperId}/matches/${match.id}`, options);
    else form.post(`/keepers/${keeperId}/matches`, options);
  };
  const errors = form.errors as Record<string, string>;
  return <form className="panel match-form" onSubmit={submit} aria-labelledby="match-form-heading">
    <div className="match-form-head"><div><h2 id="match-form-heading" ref={heading} tabIndex={-1}>{match ? t("Ndrysho ndeshjen") : t("U rezervova")}</h2>
      <p>{t("Të thirrën për ndeshje? Ruaje për 5 sekonda.")}</p></div>
      <button type="button" className="match-form-close" aria-label={t("Mbyll")} onClick={onClose}><Icon name="close" /></button></div>
    <div className="match-steps">
      <fieldset><legend>{t("Kur e ke ndeshjen?")}</legend>{pastMatch ? <p className="match-fixed-day">{displayDate(match.date)}</p>
        : <div className="match-days">{days.map(([date, label]) => <button type="button" key={date} className={form.data.played_on === date ? "selected" : ""} aria-pressed={form.data.played_on === date} onClick={() => form.setData("played_on", date)}>{label}</button>)}</div>}
        <FieldError message={errors.played_on} /></fieldset>
      <div className="match-when"><label>{t("Ora")}<select value={form.data.starts_at} onChange={event => form.setData("starts_at", event.target.value)}>{!times.includes(form.data.starts_at) && <option value={form.data.starts_at}>{form.data.starts_at}</option>}{times.map(time => <option key={time} value={time}>{time}</option>)}</select></label>
        <label>{t("Qyteti")}<select required value={form.data.city_id} onChange={event => form.setData("city_id", event.target.value)}>{cities.map(city => <option key={city.id} value={city.id}>{city.name}</option>)}</select></label></div>
      <FieldError message={errors.starts_at ?? errors.status ?? errors.city_id} />
      <details className="match-more" open={Boolean(match?.venue || match?.price || match?.notes || errors.venue || errors.price || errors.notes)}><summary>+ {t("Detaje tjera (opsionale)")}</summary><div>
        <label>{t("Fusha")}<input maxLength={120} value={form.data.venue} onChange={event => form.setData("venue", event.target.value)} placeholder={t("p.sh. Arena Sport")} /><FieldError message={errors.venue} /></label>
        <label>{t("Çmimi i dakorduar (opsional)")}<span className="match-price"><input type="number" inputMode="decimal" min="0" max="10000" step="0.01" value={form.data.price} onChange={event => form.setData("price", event.target.value)} /><b>{match?.currency ?? currency}</b></span><FieldError message={errors.price} /></label>
        <label>{t("Shënime (opsionale)")}<input maxLength={500} value={form.data.notes} onChange={event => form.setData("notes", event.target.value)} /><FieldError message={errors.notes} /></label>
      </div></details>
    </div>
    <p className="match-private">{t("Organizatorët shohin vetëm ditën, orën dhe qytetin. Fusha nuk shfaqet.")}</p>
    <div className="match-form-actions"><Button variant="outline" onClick={onClose}>{t("Mbyll")}</Button><Button type="submit" disabled={form.processing}>{form.processing ? t("Duke ruajtur...") : t("Ruaj rezervimin")}</Button></div>
  </form>;
}

/** The goalkeeper's bookings: confirm after playing, cancel, edit or delete. */
export default function MatchManager({ startBooking = false, ...props }: Props) {
  useLocale();
  const { keeperId, matches } = props;
  const [editing, setEditing] = useState<Editing | null>(startBooking ? { match: null } : null);
  const [busy, setBusy] = useState(false);
  const [asking, setAsking] = useState<{ action: "cancel" | "delete"; match: OwnMatch } | null>(null);
  const [error, setError] = useState<{ id: number; message: string } | null>(null);
  const options = (id: number) => ({ preserveScroll: true, onStart: () => { setBusy(true); setError(null); }, onFinish: () => setBusy(false),
    onError: (errors: Record<string, string>) => setError({ id, message: Object.values(errors)[0] ?? "" }) });
  const setStatus = (match: OwnMatch, status: MatchStatus) => router.patch(`/keepers/${keeperId}/matches/${match.id}/status`, { status }, options(match.id));
  const confirmAsked = () => {
    if (!asking) return;
    if (asking.action === "cancel") setStatus(asking.match, "cancelled");
    else router.delete(`/keepers/${keeperId}/matches/${asking.match.id}`, options(asking.match.id));
    setAsking(null);
  };
  const upcoming = matches.items.filter(match => match.status === "upcoming");
  const groups: [string, OwnMatch[]][] = [
    ["A u luajt ndeshja?", upcoming.filter(match => match.started && !match.needsReview)],
    ["Ndeshjet e ardhshme", upcoming.filter(match => !match.started || match.needsReview)],
    ["Historiku", matches.items.filter(match => match.status !== "upcoming")],
  ];
  return <div className="match-manager">
    <div className="match-manager-head"><MatchActivity counts={matches.counts} /></div>
    {editing && <MatchForm key={editing.match?.id ?? "new"} {...props} editing={editing} onClose={() => setEditing(null)} />}
    {matches.items.length === 0 && !editing && <div className="panel match-empty"><h2>{t("Ende pa ndeshje")}</h2><p>{t("Kur një ekip të të thërrasë dhe pranon, prek „U rezervova“. Pas ndeshjes konfirmoje dhe hyn në renditje.")}</p></div>}
    {groups.map(([title, items]) => items.length > 0 && <section className="panel match-group" key={title}><h2>{t(title)}</h2>
      <ul>{items.map(match => <li key={match.id} className={`match-row is-${match.status}`}>
        <div className="match-date"><span>{weekdayShort(match.date)}</span><strong>{match.date.slice(8)}</strong></div>
        <div className="match-info"><strong>{displayDate(match.date)}{` · ${match.time}`}</strong>
          <span>{[match.city, match.venue, match.price && `${match.price} ${match.currency}`].filter(Boolean).join(" · ")}</span>
          {match.notes && <small>{match.notes}</small>}
          <div className="match-tags"><b className={`match-status is-${match.status}`}>{t(statusLabels[match.status])}</b>{match.needsReview && match.status !== "cancelled" && <b className="match-status is-waiting">{t("Pret miratimin")}</b>}</div></div>
        <div className="match-actions">
          {match.status === "upcoming" && match.started && !match.needsReview && <button type="button" className="match-done" disabled={busy} onClick={() => setStatus(match, "completed")}><Icon name="check" size={16} /> {t("Po, u luajt")}</button>}
          {match.status === "upcoming" && <button type="button" disabled={busy} onClick={() => setAsking({ action: "cancel", match })}>{t("Anulo ndeshjen")}</button>}
          <details className="match-menu"><summary aria-label={t("Më shumë veprime")}>···</summary><div>
            <button type="button" disabled={busy} onClick={() => setEditing({ match })}>{t("Ndrysho")}</button>
            {(match.status === "completed" || (match.status === "cancelled" && match.date >= matches.today)) && <button type="button" disabled={busy} onClick={() => setStatus(match, "upcoming")}>{t("Zhbëj statusin")}</button>}
            <button type="button" disabled={busy} onClick={() => setAsking({ action: "delete", match })}>{t("Fshije")}</button>
          </div></details>
        </div>
        {error?.id === match.id && <p className="match-error" role="alert">{ui(error.message)}</p>}
      </li>)}</ul></section>)}
    {asking && <div className="logout-dialog-backdrop" onMouseDown={event => { if (event.target === event.currentTarget) setAsking(null); }} onKeyDown={event => { if (event.key === "Escape") setAsking(null); }}>
      <section className="logout-dialog" role="alertdialog" aria-modal="true" aria-labelledby="match-dialog-title" aria-describedby="match-dialog-text">
        <span className="logout-dialog-mark"><Icon name="close" size={21} /></span>
        <h2 id="match-dialog-title">{asking.action === "cancel" ? t("A je i sigurt që do ta anulosh ndeshjen?") : t("A je i sigurt që do ta fshish ndeshjen?")}</h2>
        <p id="match-dialog-text"><strong>{displayDate(asking.match.date)} · {asking.match.time}{asking.match.city && ` · ${asking.match.city}`}</strong><br />{asking.action === "cancel" ? t("Organizatorët nuk do ta shohin më këtë rezervim. Mos harro ta njoftosh ekipin.") : t("Ky veprim nuk mund të kthehet.")}</p>
        <div className="logout-dialog-actions"><button type="button" className="btn btn-outline" autoFocus onClick={() => setAsking(null)}>{t("Jo, ktheu")}</button><Button onClick={confirmAsked}>{asking.action === "cancel" ? t("Po, anuloje") : t("Po, fshije")}</Button></div>
      </section>
    </div>}
  </div>;
}
