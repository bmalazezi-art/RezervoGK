export type MatchStatus = "upcoming" | "completed" | "cancelled";

/** A booking as its owner sees it on the dashboard. */
export interface OwnMatch {
  id: number; status: MatchStatus; date: string; time: string;
  cityId: number | null; city: string | null; venue: string | null; notes: string | null;
  price: string | null; currency: string | null;
  /** The third booking on one day waits for an admin before anyone sees it. */
  needsReview: boolean;
  /** Kick-off has passed, so the match can be marked as completed. */
  started: boolean;
}

/** Bookings can only be recorded for today or tomorrow. */
export interface MatchDashboard { counts: Record<MatchStatus, number>; items: OwnMatch[]; today: string; tomorrow: string }

export interface PublicMatches { completed: number; recent: { id: number; date: string; city: string | null }[] }
