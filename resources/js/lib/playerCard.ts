import { tIn, type Locale } from "../i18n";
import { cardStats, tierLabels, type CardData, type CardTier } from "../types/card";
import type { Keeper } from "../types/goalkeeper";
import { fit, loadImage, roundRect } from "./canvas";

/** The card is drawn once, on a canvas, so the page and the shared image always look the same. */
export const CARD_W = 760, CARD_H = 1080;
/** Outline in percent: our own crest with a goal-line notch on top. The shine in player-card.css uses the same shape. */
const SHAPE = [[9, 0], [36, 0], [41, 2.6], [59, 2.6], [64, 0], [91, 0], [100, 6.5], [100, 86], [50, 100], [0, 86], [0, 6.5]];

type Theme = { metal: string[]; edge: string[]; ink: string; soft: string; accent: string };
const THEMES: Record<CardTier, Theme> = {
  bronze: { metal: ["#3b1d0e", "#8a4a22", "#c98350", "#6d3717"], edge: ["#f0b98c", "#7a3f1b", "#ffd9b8"], ink: "#fff3e8", soft: "#f3cfb1", accent: "#ffc592" },
  silver: { metal: ["#39434a", "#83919a", "#c4ced4", "#5c6971"], edge: ["#ffffff", "#7f8c94", "#f1f6f8"], ink: "#0c1619", soft: "#25343a", accent: "#0c1619" },
  gold: { metal: ["#7a5508", "#d9a520", "#ffe389", "#b27d0c"], edge: ["#fff6cf", "#a8740a", "#ffeeb0"], ink: "#241800", soft: "#4d3500", accent: "#241800" },
  elite: { metal: ["#03100e", "#0b2e28", "#13493f", "#061a17"], edge: ["#baff29", "#1c6b52", "#e6ffab"], ink: "#ffffff", soft: "#b8cdc6", accent: "#baff29" },
  special: { metal: ["#120326", "#4a1290", "#0f7f86", "#16052f"], edge: ["#baff29", "#8f5bff", "#4ff0e0"], ink: "#ffffff", soft: "#d5cdf0", accent: "#baff29" },
};

export const countryFlag = (code: string) => String.fromCodePoint(...[...code].map(letter => 127397 + letter.charCodeAt(0)));

function outline(ctx: CanvasRenderingContext2D, inset = 0) {
  const scaleX = (CARD_W - inset * 2) / CARD_W, scaleY = (CARD_H - inset * 2) / CARD_H;
  ctx.beginPath();
  SHAPE.forEach(([x, y], index) => ctx[index ? "lineTo" : "moveTo"](inset + x / 100 * CARD_W * scaleX, inset + y / 100 * CARD_H * scaleY));
  ctx.closePath();
}

function gradient(ctx: CanvasRenderingContext2D, colors: string[], x0: number, y0: number, x1: number, y1: number) {
  const fill = ctx.createLinearGradient(x0, y0, x1, y1);
  colors.forEach((color, index) => fill.addColorStop(index / (colors.length - 1), color));
  return fill;
}

/** A goal net instead of a generic texture. */
function net(ctx: CanvasRenderingContext2D, width: number, height: number, color: string, step: number) {
  ctx.strokeStyle = color; ctx.lineWidth = 1.5; ctx.beginPath();
  for (let x = -height; x < width + height; x += step) { ctx.moveTo(x, 0); ctx.lineTo(x + height, height); ctx.moveTo(x, height); ctx.lineTo(x + height, 0); }
  ctx.stroke();
}

export const hasPhoto = (photo: string) => Boolean(photo) && !photo.includes("keeper-placeholder");

/** Goalkeepers without a photo get a plain bust without a face. */
function bust(ctx: CanvasRenderingContext2D, theme: Theme) {
  const x = 452;
  const light = ctx.createRadialGradient(x, 330, 20, x, 330, 400); light.addColorStop(0, `${theme.edge[0]}a0`); light.addColorStop(1, `${theme.edge[0]}00`);
  ctx.fillStyle = light; ctx.fillRect(0, 0, CARD_W, 700);
  const skin = "#929baa", hair = "#656d79", shadow = "#414754", shirt = "#30333f", collar = "#262935";
  const part = (color: string, path: () => void) => { ctx.beginPath(); path(); ctx.closePath(); ctx.fillStyle = color; ctx.fill(); };
  // Shoulders and collar.
  part(shirt, () => { ctx.moveTo(x - 92, 520); ctx.bezierCurveTo(x - 170, 548, x - 250, 566, x - 282, 700); ctx.lineTo(x + 282, 700); ctx.bezierCurveTo(x + 250, 566, x + 170, 548, x + 92, 520); });
  part(collar, () => { ctx.moveTo(x - 94, 506); ctx.quadraticCurveTo(x - 122, 600, x - 92, 700); ctx.lineTo(x + 92, 700); ctx.quadraticCurveTo(x + 122, 600, x + 94, 506); });
  // Neck, and the shadow of the chin on it.
  part(skin, () => { ctx.moveTo(x - 84, 400); ctx.lineTo(x - 86, 520); ctx.quadraticCurveTo(x - 84, 620, x - 62, 700); ctx.lineTo(x + 62, 700); ctx.quadraticCurveTo(x + 84, 620, x + 86, 520); ctx.lineTo(x + 84, 400); });
  part(shadow, () => { ctx.moveTo(x - 86, 448); ctx.bezierCurveTo(x - 76, 540, x - 34, 572, x, 572); ctx.bezierCurveTo(x + 34, 572, x + 76, 540, x + 86, 448); });
  for (const side of [-1, 1]) {
    part(skin, () => ctx.ellipse(x + side * 117, 338, 18, 42, side * .14, 0, Math.PI * 2));
    part(shadow, () => ctx.ellipse(x + side * 117, 336, 7, 22, side * .14, 0, Math.PI * 2));
  }
  // Short sides behind the face, then the face and the hair on top.
  part(hair, () => { ctx.moveTo(x - 112, 346); ctx.lineTo(x - 118, 210); ctx.lineTo(x + 118, 210); ctx.lineTo(x + 112, 346); });
  part(skin, () => { ctx.moveTo(x - 98, 236); ctx.bezierCurveTo(x - 112, 300, x - 108, 372, x - 96, 420); ctx.bezierCurveTo(x - 72, 484, x - 34, 522, x, 522); ctx.bezierCurveTo(x + 34, 522, x + 72, 484, x + 96, 420); ctx.bezierCurveTo(x + 108, 372, x + 112, 300, x + 98, 236); });
  part(shadow, () => { ctx.moveTo(x - 104, 268); ctx.lineTo(x - 108, 170); ctx.lineTo(x + 108, 170); ctx.lineTo(x + 104, 268); ctx.quadraticCurveTo(x + 92, 238, x + 72, 228); ctx.quadraticCurveTo(x, 242, x - 66, 230); ctx.quadraticCurveTo(x - 92, 240, x - 104, 268); });
  part(hair, () => {
    ctx.moveTo(x - 118, 250); ctx.bezierCurveTo(x - 124, 190, x - 112, 130, x - 72, 108); ctx.bezierCurveTo(x - 30, 88, x + 48, 88, x + 84, 112); ctx.bezierCurveTo(x + 120, 138, x + 126, 196, x + 118, 250);
    for (const [dx, y] of [[108, 214], [96, 198], [78, 206], [66, 192], [34, 200], [20, 188], [-8, 202], [-2, 184], [-34, 206], [-48, 194], [-70, 216], [-74, 200], [-100, 226], [-106, 212]]) ctx.lineTo(x + dx, y);
  });
  // One parted lock, so the hair is not a flat cap.
  part(shadow, () => { ctx.moveTo(x - 40, 190); ctx.quadraticCurveTo(x - 34, 152, x - 2, 126); ctx.quadraticCurveTo(x - 14, 152, x - 10, 170); ctx.quadraticCurveTo(x + 2, 160, x + 14, 158); ctx.quadraticCurveTo(x - 6, 176, x - 12, 194); });
}

async function ready() {
  await document.fonts.ready;
  await Promise.all(["800 90px Manrope", "700 40px 'DM Sans'", "500 40px 'DM Sans'"].map(font => document.fonts.load(font).catch(() => null)));
}

export async function drawPlayerCard(canvas: HTMLCanvasElement, keeper: Keeper, card: CardData, locale: Locale, isCurrent = () => true, compact = false): Promise<boolean> {
  const [photo, mark] = await Promise.all([hasPhoto(keeper.photo) ? loadImage(keeper.photo) : null, loadImage("/brand/gjej-portier-mark-lime.svg"), ready()]);
  const ctx = canvas.getContext("2d");
  if (!ctx || !isCurrent()) return false;
  // In search the card is small: fewer pixels, larger text, and the city stands next to it.
  const size = compact ? .7 : 1; canvas.width = CARD_W * size; canvas.height = CARD_H * size; ctx.scale(size, size);
  const tr = (key: string) => tIn(locale, key).toLocaleUpperCase(locale);
  const theme = THEMES[card.tier];
  ctx.textBaseline = "alphabetic";

  ctx.save(); outline(ctx); ctx.clip();
  ctx.fillStyle = gradient(ctx, theme.metal, 0, 0, CARD_W, CARD_H); ctx.fillRect(0, 0, CARD_W, CARD_H);
  // Brushed metal: fixed fine lines, so the same card never looks different.
  for (let y = 0; y < CARD_H; y += 3) { ctx.fillStyle = `rgba(255,255,255,${0.012 + ((y * 37) % 11) / 320})`; ctx.fillRect(0, y, CARD_W, 1); }
  net(ctx, CARD_W, CARD_H, card.tier === "silver" || card.tier === "gold" ? "rgba(0,0,0,.07)" : "rgba(255,255,255,.07)", 46);

  // The photo fades into the metal; people use ordinary photos, not cut-outs.
  const photoH = 660;
  if (photo) {
    const layer = document.createElement("canvas"); layer.width = CARD_W; layer.height = photoH;
    const p = layer.getContext("2d");
    if (p) {
      // Faces sit near the top, so start just under the notch and crop from below.
      const scale = Math.max(CARD_W / photo.width, (photoH - 24) / photo.height);
      p.drawImage(photo, (CARD_W - photo.width * scale) / 2, 24 + Math.min(0, photoH - 24 - photo.height * scale) * .12, photo.width * scale, photo.height * scale);
      p.globalCompositeOperation = "destination-in";
      p.fillStyle = gradient(p, ["#000", "#000", "#000", "rgba(0,0,0,0)"], 0, 0, 0, photoH); p.fillRect(0, 0, CARD_W, photoH);
      ctx.drawImage(layer, 0, 0);
    }
  } else {
    const layer = document.createElement("canvas"); layer.width = CARD_W; layer.height = photoH;
    const p = layer.getContext("2d");
    if (p) {
      bust(p, theme); p.globalCompositeOperation = "destination-in";
      p.fillStyle = gradient(p, ["#000", "#000", "#000", "rgba(0,0,0,0)"], 0, 0, 0, photoH); p.fillRect(0, 0, CARD_W, photoH); ctx.drawImage(layer, 0, 0);
    }
  }
  const shade = ctx.createLinearGradient(0, 0, 330, 0); shade.addColorStop(0, "rgba(3,12,11,.88)"); shade.addColorStop(1, "rgba(3,12,11,0)");
  ctx.save(); ctx.globalAlpha = .95; const column = document.createElement("canvas"); column.width = 330; column.height = photoH;
  const c = column.getContext("2d"); if (c) { c.fillStyle = shade; c.fillRect(0, 0, 330, photoH); c.globalCompositeOperation = "destination-in"; c.fillStyle = gradient(c, ["#000", "#000", "rgba(0,0,0,0)"], 0, 0, 0, photoH); c.fillRect(0, 0, 330, photoH); ctx.drawImage(column, 0, 0); } ctx.restore();

  // Left column: rating, position, flag, verification.
  ctx.textAlign = "center"; const lx = 122; let y = 208;
  ctx.fillStyle = "#ffffff";
  if (card.overall !== null) { ctx.font = "800 132px Manrope, sans-serif"; ctx.fillText(String(card.overall), lx + 6, y); y += 62; ctx.fillStyle = "#baff29"; ctx.font = "800 48px Manrope, sans-serif"; ctx.fillText("GK", lx, y); }
  else { ctx.font = "800 104px Manrope, sans-serif"; ctx.fillText("GK", lx + 6, y); }
  ctx.fillStyle = "rgba(255,255,255,.4)"; ctx.fillRect(lx - 44, y + 28, 88, 3);
  ctx.fillStyle = "#ffffff"; ctx.font = "66px 'Apple Color Emoji', 'Segoe UI Emoji', 'Noto Color Emoji', sans-serif"; ctx.fillText(countryFlag(card.countryCode), lx, y + 106);
  if (card.verified) {
    ctx.beginPath(); ctx.arc(lx, y + 168, 29, 0, Math.PI * 2); ctx.fillStyle = "#baff29"; ctx.fill();
    ctx.strokeStyle = "#071a18"; ctx.lineWidth = 7; ctx.lineCap = "round"; ctx.lineJoin = "round"; ctx.beginPath(); ctx.moveTo(lx - 12, y + 169); ctx.lineTo(lx - 3, y + 178); ctx.lineTo(lx + 13, y + 158); ctx.stroke();
  }

  // Tier name in the top right corner.
  const tier = tr(tierLabels[card.tier]); ctx.font = "800 24px Manrope, sans-serif"; const tw = ctx.measureText(tier).width + 40;
  roundRect(ctx, CARD_W - tw - 56, 62, tw, 46, 23); ctx.fillStyle = "rgba(3,12,11,.72)"; ctx.fill(); ctx.fillStyle = theme.edge[0]; ctx.fillText(tier, CARD_W - 56 - tw / 2, 94);

  // Name and place.
  ctx.fillStyle = theme.ink; const name = keeper.name.toLocaleUpperCase(locale); fit(ctx, name, 800, "Manrope, sans-serif", compact ? 92 : 68, CARD_W - (compact ? 80 : 110)); ctx.fillText(name, CARD_W / 2, compact ? 728 : 700);
  ctx.fillStyle = theme.soft; const place = `${keeper.cityName ?? ""}, ${tIn(locale, keeper.countryName ?? "")}`; if (!compact) { fit(ctx, place, 700, "'DM Sans', sans-serif", 30, CARD_W - 140, 20); ctx.fillText(place, CARD_W / 2, 742); }
  ctx.fillStyle = gradient(ctx, ["rgba(255,255,255,0)", theme.accent, "rgba(255,255,255,0)"], 80, 0, CARD_W - 80, 0); ctx.fillRect(80, 764, CARD_W - 160, 3);

  // Own ratings when given; otherwise only facts from the profile, never made-up numbers.
  const cell = (label: string, value: string, index: number, columns: number, top: number) => {
    const x = CARD_W / 2 + (index % columns - (columns - 1) / 2) * (compact ? 222 : 190), row = top + Math.floor(index / columns) * 72;
    ctx.textAlign = "right"; ctx.fillStyle = theme.ink; ctx.font = `800 ${compact ? 62 : 48}px Manrope, sans-serif`; ctx.fillText(value, x - 4, row);
    ctx.textAlign = "left"; ctx.fillStyle = theme.soft; ctx.font = `800 ${compact ? 38 : 27}px Manrope, sans-serif`; ctx.fillText(label, x + 8, row - 4);
  };
  if (card.stats) {
    const stats = card.stats;
    cardStats.forEach(([key], index) => cell(key.toUpperCase(), String(stats[key]), index, 3, compact ? 836 : 826));
    ctx.textAlign = "center"; ctx.fillStyle = theme.soft; ctx.font = `700 ${compact ? 34 : 20}px 'DM Sans', sans-serif`; ctx.fillText(tr("Vetëvlerësim"), CARD_W / 2, compact ? 958 : 934);
  } else {
    const facts = [[tr("Ndeshje"), String(card.matches)], [tr("Vite përvojë"), String(keeper.experienceYears ?? 0)]].filter(([, value]) => value !== "0");
    ctx.textAlign = "center";
    facts.forEach(([label, value], index) => { const x = CARD_W / 2 + (index - (facts.length - 1) / 2) * 260; ctx.fillStyle = theme.ink; ctx.font = `800 ${compact ? 72 : 62}px Manrope, sans-serif`; ctx.fillText(value, x, 838); ctx.fillStyle = theme.soft; ctx.font = `700 ${compact ? 34 : 24}px 'DM Sans', sans-serif`; ctx.fillText(label, x, compact ? 880 : 874); });
    ctx.fillStyle = theme.ink; ctx.font = `800 ${compact ? 40 : 30}px Manrope, sans-serif`; ctx.fillText(keeper.formats.join(" · "), CARD_W / 2, facts.length ? (compact ? 934 : 924) : 850);
  }
  if (mark && !(compact && card.stats)) { ctx.beginPath(); ctx.arc(CARD_W / 2, 990, 36, 0, Math.PI * 2); ctx.fillStyle = "#071a18"; ctx.fill(); ctx.drawImage(mark, CARD_W / 2 - 23, 967, 46, 46); }
  ctx.restore();

  // Two bevelled edges.
  ctx.lineJoin = "round";
  outline(ctx, 5); ctx.strokeStyle = gradient(ctx, theme.edge, 0, 0, CARD_W, CARD_H); ctx.lineWidth = 10; ctx.stroke();
  outline(ctx, 20); ctx.globalAlpha = .55; ctx.lineWidth = 2.5; ctx.stroke(); ctx.globalAlpha = 1;
  return true;
}

export type ShareFormat = "story" | "post";

/** The image people post: 9:16 for stories and TikTok, 4:5 for a WhatsApp, Facebook or Instagram post. */
export async function drawCardPoster(keeper: Keeper, card: CardData, locale: Locale, format: ShareFormat): Promise<HTMLCanvasElement | null> {
  const front = document.createElement("canvas");
  if (!await drawPlayerCard(front, keeper, card, locale)) return null;
  const story = format === "story", W = 1080, H = story ? 1920 : 1350;
  const canvas = document.createElement("canvas"); canvas.width = W; canvas.height = H;
  const ctx = canvas.getContext("2d"); if (!ctx) return null;
  const logo = await loadImage("/brand/gjej-portier-logo-on-dark.svg");
  ctx.fillStyle = gradient(ctx, ["#04100e", "#0b2b26", "#04100e"], 0, 0, 0, H); ctx.fillRect(0, 0, W, H);
  net(ctx, W, H, "rgba(186,255,41,.05)", 74);
  // Floodlights from both corners and a glow behind the card in its own colour.
  for (const x of [0, W]) { const light = ctx.createRadialGradient(x, 0, 10, x, 0, 760); light.addColorStop(0, "rgba(225,255,190,.34)"); light.addColorStop(1, "rgba(225,255,190,0)"); ctx.fillStyle = light; ctx.fillRect(0, 0, W, H); }
  const cardH = story ? 1190 : 930, cardW = cardH * CARD_W / CARD_H, top = story ? 290 : 148;
  const glow = ctx.createRadialGradient(W / 2, top + cardH / 2, 60, W / 2, top + cardH / 2, cardH * .72);
  glow.addColorStop(0, `${THEMES[card.tier].edge[0]}77`); glow.addColorStop(1, `${THEMES[card.tier].edge[0]}00`); ctx.fillStyle = glow; ctx.fillRect(0, 0, W, H);
  const logoH = story ? 106 : 76; if (logo) ctx.drawImage(logo, (W - logoH * 3.772) / 2, story ? 126 : 42, logoH * 3.772, logoH);
  ctx.save(); ctx.shadowColor = "rgba(0,0,0,.7)"; ctx.shadowBlur = 60; ctx.shadowOffsetY = 26; ctx.drawImage(front, (W - cardW) / 2, top, cardW, cardH); ctx.restore();
  // Kept above the part of a story that Instagram and TikTok cover with their own buttons.
  const boxY = top + cardH + (story ? 52 : 28), boxH = story ? 150 : 122, link = `${window.location.host}${keeper.url ?? ""}`;
  ctx.textAlign = "center"; roundRect(ctx, 110, boxY, W - 220, boxH, 36); ctx.fillStyle = "#baff29"; ctx.fill(); ctx.fillStyle = "#071a18";
  ctx.font = `700 ${story ? 34 : 29}px 'DM Sans', sans-serif`; ctx.fillText(tIn(locale, "Të duhet portier? Më gjen këtu 👇"), W / 2, boxY + (story ? 54 : 44));
  fit(ctx, link, 800, "Manrope, sans-serif", story ? 50 : 44, W - 290, 24); ctx.fillText(link, W / 2, boxY + (story ? 114 : 94));
  return canvas;
}
