export type CardStat = "div" | "han" | "kic" | "ref" | "spd" | "pos";
export type CardTier = "bronze" | "silver" | "gold" | "elite" | "special";

export interface CardData {
  /** Self-reported; null until the goalkeeper fills them in. */
  stats: Record<CardStat, number> | null; overall: number | null;
  /** Earned with verification and matches, never with the self-reported numbers. */
  tier: CardTier;
  verified: boolean; matches: number; countryCode: string;
  /** Only on the profile and dashboard, not in search results. */
  rank?: number | null; inSearch?: boolean;
}
export interface CardRules { weights: Record<CardStat, number>; min: number; max: number; budget: number; silver: number; gold: number; elite: number }

export const cardStats: [CardStat, string][] = [["div", "Hedhja"], ["han", "Kapja"], ["kic", "Goditja"], ["ref", "Reflekset"], ["spd", "Shpejtësia"], ["pos", "Pozicionimi"]];
export const tierLabels: Record<CardTier, string> = { bronze: "Bronz", silver: "Argjend", gold: "Ar", elite: "Elitë", special: "Portieri i muajit" };
