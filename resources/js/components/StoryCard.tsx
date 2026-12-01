import { useEffect, useRef, useState } from "react";
import { getLocale, localeNames, locales, t, tIn, useLocale, type Locale } from "../i18n";
import { Button } from "./marketplace";
import { formatKeeperPrice } from "../lib/pricing";
import { keeperCityNames } from "../lib/keeperLabels";
import { KEEPER_LEVELS } from "../lib/keeperDetails";
import type { PublicKeeper } from "../types/goalkeeper";

const W = 1080, H = 1920;
const NAVY = "#071a18", LIME = "#baff29";

const loadImage = (src: string) => new Promise<HTMLImageElement | null>(resolve => {
  const image = new Image();
  image.crossOrigin = "anonymous";
  image.onload = () => resolve(image);
  image.onerror = () => resolve(null);
  image.src = src;
});

function roundRect(ctx: CanvasRenderingContext2D, x: number, y: number, w: number, h: number, r: number) {
  ctx.beginPath(); ctx.moveTo(x + r, y); ctx.arcTo(x + w, y, x + w, y + h, r); ctx.arcTo(x + w, y + h, x, y + h, r); ctx.arcTo(x, y + h, x, y, r); ctx.arcTo(x, y, x + w, y, r); ctx.closePath();
}

/** Largest font size (down to min) at which the text fits the width. */
function fit(ctx: CanvasRenderingContext2D, text: string, weight: number, family: string, size: number, maxWidth: number, min = 30) {
  for (; size > min; size -= 2) { ctx.font = `${weight} ${size}px ${family}`; if (ctx.measureText(text).width <= maxWidth) break; }
  return size;
}

/** Draws a 9:16 story image of the profile: photo, name, cities, level, price and the profile link. */
export async function drawStoryCard(keeper: PublicKeeper, origin: string, locale: Locale): Promise<HTMLCanvasElement | null> {
  const tr = (key: string) => tIn(locale, key);
  await document.fonts.ready;
  await Promise.all(["800 90px Manrope", "700 40px 'DM Sans'", "500 40px 'DM Sans'"].map(font => document.fonts.load(font).catch(() => null)));
  const canvas = document.createElement("canvas"); canvas.width = W; canvas.height = H;
  const ctx = canvas.getContext("2d"); if (!ctx) return null;
  ctx.textAlign = "center"; ctx.textBaseline = "alphabetic";

  const bg = ctx.createRadialGradient(W / 2, 520, 80, W / 2, 700, 1300); bg.addColorStop(0, "#15413a"); bg.addColorStop(1, NAVY);
  ctx.fillStyle = bg; ctx.fillRect(0, 0, W, H);

  const [logo, photo] = await Promise.all([loadImage("/brand/gjej-portier-logo-on-dark.svg"), loadImage(keeper.photo)]);
  if (logo) ctx.drawImage(logo, (W - 434) / 2, 120, 434, 115);

  // Photo, cropped to fill a rounded square with a lime frame.
  const size = 600, px = (W - size) / 2, py = 320;
  ctx.save(); roundRect(ctx, px - 10, py - 10, size + 20, size + 20, 70); ctx.fillStyle = LIME; ctx.fill(); ctx.restore();
  ctx.save(); roundRect(ctx, px, py, size, size, 62); ctx.clip(); ctx.fillStyle = "#0e2f2a"; ctx.fillRect(px, py, size, size);
  if (photo) { const scale = Math.max(size / photo.width, size / photo.height); const w = photo.width * scale, h = photo.height * scale; ctx.drawImage(photo, px + (size - w) / 2, py + (size - h) / 2, w, h); }
  ctx.restore();

  // "PORTIER" tag overlapping the bottom of the photo.
  ctx.font = "800 34px Manrope, sans-serif"; const tag = tr("PORTIER").toLocaleUpperCase(locale); const tw = ctx.measureText(tag).width + 70;
  roundRect(ctx, (W - tw) / 2, py + size - 6, tw, 70, 35); ctx.fillStyle = LIME; ctx.fill();
  ctx.fillStyle = NAVY; ctx.fillText(tag, W / 2, py + size + 41);

  let y = py + size + 175;
  ctx.fillStyle = "white"; fit(ctx, keeper.name, 800, "Manrope, sans-serif", 96, 960); ctx.fillText(keeper.name, W / 2, y);
  y += 78; ctx.fillStyle = "#c7d4d0"; const place = `📍 ${keeperCityNames(keeper).join(" · ")}${keeper.countryName ? `, ${tr(keeper.countryName)}` : ""}`;
  fit(ctx, place, 500, "'DM Sans', sans-serif", 44, 960); ctx.fillText(place, W / 2, y);

  // Chips: level, formats, height.
  const level = KEEPER_LEVELS.find(([code]) => code === keeper.level)?.[1];
  const chips = [level && tr(level), keeper.formats.join(" · "), keeper.heightCm ? `${keeper.heightCm} cm` : null].filter(Boolean) as string[];
  ctx.font = "700 38px 'DM Sans', sans-serif"; const gap = 18; const widths = chips.map(chip => ctx.measureText(chip).width + 64);
  let x = (W - (widths.reduce((a, b) => a + b, 0) + gap * (chips.length - 1))) / 2; y += 70;
  chips.forEach((chip, i) => { roundRect(ctx, x, y, widths[i], 76, 38); ctx.fillStyle = "rgba(255,255,255,.09)"; ctx.fill(); ctx.strokeStyle = "rgba(186,255,41,.55)"; ctx.lineWidth = 3; ctx.stroke(); ctx.fillStyle = "white"; ctx.fillText(chip, x + widths[i] / 2, y + 51); x += widths[i] + gap; });

  y += 210; ctx.fillStyle = LIME; ctx.font = "800 110px Manrope, sans-serif"; const price = formatKeeperPrice(keeper); ctx.fillText(price, W / 2, y);
  ctx.fillStyle = "#c7d4d0"; ctx.font = "500 40px 'DM Sans', sans-serif"; ctx.fillText(tr("për ndeshje · direkt në WhatsApp"), W / 2, y + 62);

  // Link box at the bottom.
  const link = `${origin.replace(/^https?:\/\//, "")}${keeper.url ?? ""}`;
  roundRect(ctx, 80, H - 330, W - 160, 210, 40); ctx.fillStyle = LIME; ctx.fill();
  ctx.fillStyle = NAVY; ctx.font = "700 40px 'DM Sans', sans-serif"; ctx.fillText(tr("Më gjen këtu 👇"), W / 2, H - 252);
  fit(ctx, link, 800, "Manrope, sans-serif", 58, W - 240); ctx.fillText(link, W / 2, H - 172);

  return canvas;
}

const toPng = (canvas: HTMLCanvasElement) => new Promise<Blob | null>(resolve => canvas.toBlob(resolve, "image/png"));

/** Button and preview for the story image: share it straight to Instagram/TikTok on phones, download it elsewhere.
 * The preview is the canvas itself; the PNG is only encoded when it is shared or downloaded, since that is the slow part. */
export function StoryCardButton({ keeper, disabled = false }: { keeper: PublicKeeper; disabled?: boolean }) {
  useLocale();
  const [canvas, setCanvas] = useState<HTMLCanvasElement | null>(null);
  const [busy, setBusy] = useState(false);
  const [status, setStatus] = useState("");
  const [cardLocale, setCardLocale] = useState<Locale>(getLocale());
  const preview = useRef<HTMLDivElement>(null);
  useEffect(() => {
    const box = preview.current; if (!box || !canvas) return;
    canvas.setAttribute("role", "img"); canvas.setAttribute("aria-label", t("Karta e profilit për story"));
    box.replaceChildren(canvas);
  }, [canvas]);
  const fileName = `gjej-portier-${keeper.slug ?? keeper.id}-${cardLocale}.png`;
  const create = async (locale: Locale) => {
    setBusy(true); setStatus(""); setCardLocale(locale);
    const drawn = await drawStoryCard(keeper, window.location.origin, locale);
    setBusy(false);
    if (!drawn) { setStatus(t("Karta nuk u krijua. Provo përsëri.")); return; }
    setCanvas(drawn);
  };
  const png = async () => {
    if (!canvas) return null;
    setBusy(true); const blob = await toPng(canvas); setBusy(false);
    if (!blob) setStatus(t("Karta nuk u krijua. Provo përsëri."));
    return blob;
  };
  const save = (blob: Blob) => { const url = URL.createObjectURL(blob); const a = document.createElement("a"); a.href = url; a.download = fileName; a.click(); setTimeout(() => URL.revokeObjectURL(url), 10_000); };
  const download = async () => { const blob = await png(); if (blob) save(blob); };
  const share = async () => {
    const blob = await png(); if (!blob) return;
    const file = new File([blob], fileName, { type: "image/png" });
    if (navigator.canShare?.({ files: [file] })) {
      try { await navigator.share({ files: [file], text: `${window.location.origin}${keeper.url ?? ""}` }); } catch { /* closed by the user */ }
      return;
    }
    save(blob); setStatus(t("Fotoja u shkarkua. Hape Instagram-in ose TikTok-un dhe ngarkoje si story."));
  };
  return <div className="story-card">
    {!canvas ? <Button variant="outline" onClick={() => void create(getLocale())} disabled={disabled || busy}>{busy ? t("Duke krijuar...") : `📸 ${t("Krijo kartë për Instagram / TikTok")}`}</Button>
      : <div className="story-card-preview">
        <div className="story-card-languages" role="group" aria-label={t("Gjuha e kartës")}>{locales.map(locale => <button key={locale} type="button" className={locale === cardLocale ? "is-active" : ""} aria-pressed={locale === cardLocale} disabled={busy} onClick={() => void create(locale)}>{localeNames[locale]}</button>)}</div>
        <div ref={preview} className="story-card-canvas" style={busy ? { opacity: .6 } : undefined} />
        <div className="story-card-actions"><Button onClick={() => void share()} disabled={busy}>{t("Shpërndaje")}</Button><Button variant="outline" onClick={() => void download()} disabled={busy}>{t("Shkarko")}</Button><button type="button" className="text-link" onClick={() => setCanvas(null)}>{t("Mbyll")}</button></div>
        <p>{t("Postoje si story dhe vendos linkun e profilit. Ekipet të gjejnë direkt.")}</p>
      </div>}
    {status && <p className="overview-profile-note" role="status">{status}</p>}
  </div>;
}
