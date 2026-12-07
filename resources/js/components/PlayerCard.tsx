import { useEffect, useRef, useState, type PointerEvent } from "react";
import { getLocale, t, useLocale } from "../i18n";
import { saveImage, toPng } from "../lib/canvas";
import { keeperAvailability } from "../lib/keeperLabels";
import { CARD_H, CARD_W, drawCardPoster, drawPlayerCard, type ShareFormat } from "../lib/playerCard";
import { cardStats, tierLabels, type CardData } from "../types/card";
import type { Keeper, PublicKeeper } from "../types/goalkeeper";
import { Button, Icon } from "./marketplace";
import "../../css/player-card.css";

type CardProps = { keeper: PublicKeeper; card: CardData };

/** The card itself. It leans towards the pointer and a shine runs over it; with reduced motion it stays still. */
export function PlayerCard({ keeper, card, compact = false }: { keeper: Keeper; card: CardData; compact?: boolean }) {
  const locale = useLocale();
  const canvas = useRef<HTMLCanvasElement>(null);
  const frame = useRef<HTMLDivElement>(null);
  const drawing = useRef(0);
  const look = JSON.stringify([card, keeper.photo, keeper.name, keeper.cityName, keeper.formats, locale]);
  useEffect(() => {
    const run = ++drawing.current;
    if (canvas.current) void drawPlayerCard(canvas.current, keeper, card, locale, () => run === drawing.current, compact);
    return () => { drawing.current++; };
    // eslint-disable-next-line react-hooks/exhaustive-deps -- "look" holds everything that is drawn
  }, [look]);
  const lean = (event: PointerEvent<HTMLDivElement>) => {
    const box = event.currentTarget.getBoundingClientRect();
    const x = (event.clientX - box.left) / box.width, y = (event.clientY - box.top) / box.height;
    frame.current?.style.setProperty("--rx", `${(0.5 - y) * 16}deg`); frame.current?.style.setProperty("--ry", `${(x - 0.5) * 20}deg`); frame.current?.style.setProperty("--shine", `${(x - 0.5) * 60}%`);
  };
  const rest = () => ["--rx", "--ry", "--shine"].forEach(name => frame.current?.style.removeProperty(name));
  const label = [keeper.name, "GK", card.overall !== null && `${t("Nota")} ${card.overall}`, t(tierLabels[card.tier]), card.verified && t("Portier i verifikuar"), keeper.city,
    ...(card.stats ? cardStats.map(([key, name]) => `${t(name)} ${card.stats?.[key]}`) : [])].filter(Boolean).join(", ");
  return <div className={`player-card tier-${card.tier}`} onPointerMove={lean} onPointerLeave={rest}><div className="player-card-frame" ref={frame}>
    <canvas ref={canvas} width={CARD_W} height={CARD_H} role="img" aria-label={label} /><span className="player-card-shine" aria-hidden="true" />
  </div></div>;
}

/** Makes the image to post: story or post size, shared from the phone or downloaded. */
export function CardShare({ keeper, card }: CardProps) {
  useLocale();
  const [busy, setBusy] = useState(false);
  const [status, setStatus] = useState("");
  const [format, setFormat] = useState<ShareFormat>("story");
  const create = async () => {
    setBusy(true); setStatus("");
    const poster = await drawCardPoster(keeper, card, getLocale(), format);
    const blob = poster && await toPng(poster).catch(() => null);
    setBusy(false);
    if (!blob) setStatus(t("Karta nuk u krijua. Provo përsëri."));
    return blob ? { blob, name: `gjej-portier-${keeper.slug ?? keeper.id}-${format}.png` } : null;
  };
  const share = async () => {
    const image = await create(); if (!image) return;
    const file = new File([image.blob], image.name, { type: "image/png" });
    if (navigator.canShare?.({ files: [file] })) {
      try { await navigator.share({ files: [file], text: `${window.location.origin}${keeper.url ?? ""}` }); return; } catch (error) { if (error instanceof DOMException && error.name === "AbortError") return; }
    }
    saveImage(image.blob, image.name); setStatus(t("Fotoja u shkarkua. Tani mund ta postosh."));
  };
  const download = async () => { const image = await create(); if (image) saveImage(image.blob, image.name); };
  return <div className="card-share">
    <div className="card-share-formats" role="group" aria-label={t("Madhësia e fotos")}>{([["story", "Story / TikTok"], ["post", "Postim"]] as [ShareFormat, string][]).map(([id, name]) => <button type="button" key={id} aria-pressed={format === id} onClick={() => setFormat(id)}>{t(name)}</button>)}</div>
    <div className="card-share-actions"><Button onClick={() => void share()} disabled={busy}><Icon name="share" size={18} /> {busy ? t("Duke krijuar...") : t("Shpërndaje kartën")}</Button><Button variant="outline" onClick={() => void download()} disabled={busy}>{t("Shkarko")}</Button></div>
    {status && <p role="status">{status}</p>}
  </div>;
}

function CardDialog({ keeper, card, onClose }: CardProps & { onClose: () => void }) {
  const close = useRef<HTMLButtonElement>(null);
  useEffect(() => {
    const before = document.activeElement as HTMLElement | null, overflow = document.body.style.overflow;
    const onKey = (event: KeyboardEvent) => { if (event.key === "Escape") onClose(); };
    document.body.style.overflow = "hidden"; window.addEventListener("keydown", onKey); close.current?.focus();
    return () => { document.body.style.overflow = overflow; window.removeEventListener("keydown", onKey); before?.focus(); };
    // eslint-disable-next-line react-hooks/exhaustive-deps -- set up once per opening
  }, []);
  return <div className="card-dialog" role="dialog" aria-modal="true" aria-label={t("Karta e portierit")} onMouseDown={event => { if (event.target === event.currentTarget) onClose(); }}>
    <button ref={close} type="button" className="card-dialog-close" aria-label={t("Mbyll")} onClick={onClose}><Icon name="close" /></button>
    <PlayerCard keeper={keeper} card={card} /><CardShare keeper={keeper} card={card} />
  </div>;
}

/** The card on a public profile, next to what the site knows about the goalkeeper. */
export function ProfileCard({ keeper, card }: CardProps) {
  useLocale();
  const [open, setOpen] = useState(false);
  const facts: [string, string][] = [
    ...(card.rank ? [[t("Renditja në :country", { country: t(keeper.countryName ?? "") }), `#${card.rank}`] as [string, string]] : []),
    ...(card.matches ? [[t("Ndeshje të luajtura"), String(card.matches)] as [string, string]] : []),
    [t("Disponueshmëria"), keeperAvailability(keeper)],
    ...(card.verified ? [[t("Profili"), t("I verifikuar")] as [string, string]] : []),
  ];
  return <section className="profile-card-band" aria-labelledby="player-card-heading"><div className="section profile-card-inner">
    <button type="button" className="profile-card-open" aria-label={t("Hape kartën në madhësi të plotë")} onClick={() => setOpen(true)}><PlayerCard keeper={keeper} card={card} /></button>
    <div className="profile-card-copy"><div className="eyebrow light"><span /> {t(tierLabels[card.tier])}</div><h2 id="player-card-heading">{t("Karta e portierit")}</h2>
      <dl>{facts.map(([label, value]) => <div key={label}><dt>{label}</dt><dd>{value}</dd></div>)}</dl>
      {card.stats && <p>{t("Aftësitë i ka vlerësuar vetë portieri. Gjej portier nuk i verifikon.")}</p>}
      <Button onClick={() => setOpen(true)}><Icon name="share" size={18} /> {t("Hape dhe shpërndaje")}</Button></div>
  </div>{open && <CardDialog keeper={keeper} card={card} onClose={() => setOpen(false)} />}</section>;
}
