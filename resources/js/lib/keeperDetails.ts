import type { KeeperFoot, KeeperLevel, KeeperPlayType, PublicKeeper } from "../types/goalkeeper";

/** Optional goalkeeper details: codes come from the server, labels are Albanian keys for t(). */
export const KEEPER_LEVELS: [KeeperLevel, string][] = [["professional", "Profesionist"], ["semi_pro", "Gjysmë-profesionist"], ["amateur", "Amator"], ["recreational", "Rekreativ"]];
export const KEEPER_PLAY_TYPES: [KeeperPlayType, string][] = [["futsal", "Futsal"], ["veterans", "Veteranë"], ["sunday_league", "Liga e së dielës"], ["tournaments", "Turne"]];
export const KEEPER_FEET: [KeeperFoot, string][] = [["right", "E djathta"], ["left", "E majta"], ["both", "Të dyja"]];

const label = <T extends string>(list: [T, string][], code?: T | null) => list.find(([value]) => value === code)?.[1] ?? null;

/** The filled-in details as [heading, value] pairs, already translated; empty fields are left out. */
export function keeperDetailRows(keeper: PublicKeeper, t: (key: string) => string): [string, string][] {
  const rows: [string, string | null][] = [
    ["NIVELI", label(KEEPER_LEVELS, keeper.level) && t(label(KEEPER_LEVELS, keeper.level)!)],
    ["LUAN NË", keeper.playTypes?.length ? keeper.playTypes.map(code => t(label(KEEPER_PLAY_TYPES, code) ?? code)).join(" · ") : null],
    ["KLUBI", keeper.currentClub?.trim() || null],
    ["KËMBA", label(KEEPER_FEET, keeper.preferredFoot) && t(label(KEEPER_FEET, keeper.preferredFoot)!)],
    ["GJATËSIA", keeper.heightCm ? `${keeper.heightCm} cm` : null],
  ];
  return rows.filter((row): row is [string, string] => Boolean(row[1])).map(([heading, value]) => [t(heading), value]);
}
