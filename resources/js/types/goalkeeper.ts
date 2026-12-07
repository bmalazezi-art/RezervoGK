import type { CardData } from "./card";
import type { PriceCurrency } from "../lib/pricing";
import type { WeeklyHour } from "../components/WeeklyHours";

export interface Keeper {
  id: number;
  slug?: string;
  url?: string;
  verifiedByAdmin?: boolean;
  name: string;
  city: string;
  cityName?: string;
  countryName?: string;
  /** Primary city first, then the other cities the goalkeeper plays in. */
  cities?: KeeperCity[];
  /** City of the shown availability date, only for goalkeepers in more than one city. */
  availableCityName?: string | null;
  availableOn?: string | null;
  availabilityKind?: "today" | "tomorrow" | "date" | "none";
  price: number;
  priceAmount: string;
  priceMinor: number;
  currency: PriceCurrency;
  formats: string[];
  photo: string;
  /** Shown in search instead of the photo when the goalkeeper chose the card. */
  searchCard?: CardData | null;
  experienceYears?: number;
  available: string;
  phone: string;
  whatsapp?: string | null;
  featured: boolean;
  availabilityDates?: string[];
  /** When the goalkeeper is already taken: day, time and city, never the pitch. */
  bookedSlots?: BookedSlot[];
  requestedDate?: string | null;
  availableOnRequestedDate?: boolean | null;
}

export interface PublicKeeper extends Keeper {
  bio: string;
  languages: string[];
  experienceYears: number;
  level?: KeeperLevel | null;
  playTypes?: KeeperPlayType[];
  currentClub?: string | null;
  preferredFoot?: KeeperFoot | null;
  heightCm?: number | null;
  weeklyHours: WeeklyHour[];
  availabilityDates: string[];
}

export type KeeperLevel = "professional" | "semi_pro" | "amateur" | "recreational";
export type KeeperPlayType = "futsal" | "veterans" | "sunday_league" | "tournaments";
export type KeeperFoot = "right" | "left" | "both";

export interface BookedSlot { date: string; day: "today" | "tomorrow" | "date"; time: string; city: string | null }
export interface KeeperCity { id: number; name: string }
export interface CityOption { id: number; name: string; country_id: number; currencies: PriceCurrency[]; defaultCurrency: PriceCurrency }
export interface CountryOption { id: number; name: string; region?: "balkans" | "europe" | "america" | "oceania"; currencies: PriceCurrency[]; defaultCurrency: PriceCurrency }
export interface BrowseFilters {
  city_id: string;
  country_id: string;
  /** Null while every currency is shown: prices can only be filtered within one currency. */
  max_price: number | null;
  /** Empty when no currency is chosen: the list then shows every currency. */
  currency: PriceCurrency | "";
  format: string;
  date: string;
  /** "1" shows only goalkeepers whose profile an admin has verified. */
  verified?: "" | "1";
}

export interface CalendarDay { iso: string; day: string; date: number; available: boolean; cityId?: number | null; cityName?: string | null }
