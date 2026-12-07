import { router, useForm } from "@inertiajs/react";
import { useState, type FormEvent } from "react";
import { t, ui, useLocale } from "../i18n";
import { cardStats, tierLabels, type CardData, type CardRules, type CardStat, type CardTier } from "../types/card";
import type { PublicKeeper } from "../types/goalkeeper";
import { CardShare, PlayerCard } from "./PlayerCard";
import { Button } from "./marketplace";

/** Dashboard editor: spread the points over six attributes and watch the card change. */
export default function CardEditor({ keeper, card, rules, canShare }: { keeper: PublicKeeper; card: CardData; rules: CardRules; canShare: boolean }) {
  useLocale();
  const form = useForm<Record<CardStat, number>>(card.stats ?? { div: 60, han: 60, kic: 60, ref: 60, spd: 60, pos: 60 });
  const left = rules.budget - cardStats.reduce((sum, [key]) => sum + form.data[key], 0);
  const overall = Math.round(cardStats.reduce((sum, [key]) => sum + form.data[key] * rules.weights[key], 0) / 100);
  const preview = { ...card, stats: form.data, overall };
  const unsaved = card.stats === null || form.isDirty;
  // Stops at the budget instead of letting a slider run past it.
  const change = (key: CardStat, value: number) => form.setData(key, Math.min(value, form.data[key] + Math.max(left, 0)));
  const submit = (event: FormEvent) => { event.preventDefault(); form.put(`/keepers/${keeper.id}/card`, { preserveScroll: true, onSuccess: () => form.setDefaults() }); };
  const [saving, setSaving] = useState(false);
  const showInSearch = (value: boolean) => router.put(`/keepers/${keeper.id}/card/search`, { card_in_search: value }, { preserveScroll: true, preserveState: true, onStart: () => setSaving(true), onFinish: () => setSaving(false) });
  const error = Object.values(form.errors as Record<string, string>)[0];
  const tiers: [CardTier, string][] = [
    ["bronze", t("Çdo portier")], ["silver", t("Profil i verifikuar ose :count ndeshje", { count: rules.silver })],
    ["gold", t("Profil i verifikuar dhe :count ndeshje", { count: rules.gold })], ["elite", t("Profil i verifikuar dhe :count ndeshje", { count: rules.elite })],
    ["special", t("Fituesi i muajit të kaluar në renditje")],
  ];
  return <div className="card-editor">
    <div className="card-editor-stage"><PlayerCard keeper={keeper} card={preview} />
      {unsaved ? <p>{t("Ruaje kartën, pastaj shpërndaje.")}</p> : canShare ? <CardShare keeper={keeper} card={card} /> : <p>{t("Karta mund të shpërndahet kur profili yt është publik.")}</p>}</div>
    <div className="card-editor-side">
      <section className="panel card-search-choice"><h2>{t("Çka shohin organizatorët te kërkimi?")}</h2>
        <div role="group" aria-label={t("Çka shohin organizatorët te kërkimi?")}>{([[false, "Fotoja e profilit"], [true, "Karta e portierit"]] as const).map(([value, label]) => <button key={label} type="button" aria-pressed={Boolean(card.inSearch) === value} disabled={saving} onClick={() => { if (Boolean(card.inSearch) !== value) showInSearch(value); }}>{value ? <i className={`tier-${card.tier}`} /> : <img src={keeper.photo} alt="" />}<span>{t(label)}</span></button>)}</div>
      </section>
      <form className="panel card-editor-form" onSubmit={submit}><div className="card-editor-head"><div><h2>{t("Aftësitë e tua")}</h2><p>{t("Vlerësohu vetë, sinqerisht. Në kartë shkruan që është vetëvlerësim.")}</p></div><div className="card-points"><strong>{left}</strong><span>{t("pikë të mbetura")}</span></div></div>
        {cardStats.map(([key, name]) => <label key={key} className="card-slider"><span><b>{key.toUpperCase()}</b> {t(name)}</span><output>{form.data[key]}</output><input type="range" min={rules.min} max={rules.max} value={form.data[key]} onChange={event => change(key, Number(event.target.value))} /></label>)}
        {error && <p className="card-editor-error" role="alert">{ui(error)}</p>}
        <Button type="submit" disabled={form.processing || !unsaved}>{form.processing ? t("Duke ruajtur...") : unsaved ? t("Ruaje kartën") : t("Karta u ruajt.")}</Button>
        <details><summary>{t("Si llogaritet nota?")}</summary><p>{cardStats.map(([key]) => `${key.toUpperCase()} ${rules.weights[key]}%`).join(" + ")}. {t("Të gjithë kanë të njëjtat :count pikë për t'i shpërndarë.", { count: rules.budget })}</p></details>
      </form>
      <section className="panel card-tiers"><h2>{t("Ngjyra e kartës fitohet")}</h2><p>{t("Nuk varet nga nota që ia jep vetes.")}</p><ul>{tiers.map(([tier, rule]) => <li key={tier} className={tier === card.tier ? "is-current" : ""}><i className={`tier-${tier}`} /><span><strong>{t(tierLabels[tier])}</strong><small>{rule}</small></span>{tier === card.tier && <b>{t("E jotja")}</b>}</li>)}</ul></section>
    </div>
  </div>;
}
