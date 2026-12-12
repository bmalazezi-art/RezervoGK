<?php

namespace App\Support;

use App\Models\City;
use App\Models\Country;
use App\Models\GoalkeeperProfile;

class GoalkeeperPricing
{
    public const CURRENCIES = ['EUR', 'ALL', 'MKD', 'USD', 'AUD', 'CAD'];

    private const FEATURED_CITIES = [
        'XK' => ['Prishtinë', 'Prizren', 'Pejë', 'Ferizaj', 'Gjilan', 'Gjakovë', 'Mitrovicë', 'Vushtrri', 'Suharekë', 'Rahovec', 'Podujevë', 'Lipjan',
            'Drenas', 'Fushë Kosovë', 'Skënderaj', 'Malishevë', 'Viti', 'Deçan', 'Istog', 'Klinë', 'Kamenicë', 'Kaçanik'],
        'AL' => ['Tiranë', 'Durrës', 'Shkodër', 'Elbasan', 'Vlorë', 'Fier', 'Korçë', 'Berat', 'Lushnjë', 'Lezhë', 'Kamëz', 'Kavajë'],
        'MK' => ['Shkup', 'Tetovo', 'Bitola', 'Kumanovo', 'Prilep', 'Ohrid', 'Gostivar', 'Struga', 'Veles', 'Štip', 'Kičevo', 'Strumica'],
        'ME' => ['Podgoricë', 'Ulqin', 'Tivar', 'Tuz', 'Plavë', 'Budva'],
        'NL' => ['Amsterdam', 'Rotterdam', 'Bussum'],
        'US' => ['New York', 'Bridgeport', 'Salt Lake City', 'Portland', 'Boston', 'Brownsville', 'Atlanta', 'San Diego'],
        'AU' => ['Sydney', 'Melbourne', 'Brisbane', 'Perth', 'Adelaide'],
        'CA' => ['Toronto', 'Montreal', 'Vancouver', 'Calgary', 'Ottawa'],
        'DE' => ['Berlin', 'München', 'Hamburg', 'Frankfurt', 'Stuttgart', 'Dortmund', 'Düsseldorf', 'Bielefeld', 'Gütersloh'],
        'AT' => ['Wien', 'Graz', 'Linz', 'Salzburg', 'Innsbruck'],
        'FR' => ['Paris', 'Lyon', 'Marseille', 'Toulouse', 'Strasbourg'],
    ];

    /** The Balkan countries first, then the newer ones further down the list. */
    public const COUNTRY_ORDER = "CASE code WHEN 'XK' THEN 1 WHEN 'AL' THEN 2 WHEN 'MK' THEN 3 WHEN 'ME' THEN 4 ELSE 5 END";

    /** Groups the country list: the Balkans, the rest of Europe, America and Australia. */
    public static function region(?string $country): string
    {
        return match ($country) {
            'XK', 'AL', 'MK', 'ME' => 'balkans', 'US', 'CA' => 'america', 'AU' => 'oceania', default => 'europe',
        };
    }

    public static function allowed(?string $country): array
    {
        return match ($country) {
            'XK' => ['EUR'], 'AL' => ['ALL', 'EUR'], 'MK' => ['MKD', 'EUR'], 'ME' => ['EUR'], 'NL' => ['EUR'], 'US' => ['USD'], 'AU' => ['AUD'],
            'CA' => ['CAD'], 'DE' => ['EUR'], 'AT' => ['EUR'], 'FR' => ['EUR'], default => [],
        };
    }

    public static function defaultCurrency(?string $country): string
    {
        return self::allowed($country)[0] ?? 'EUR';
    }

    // Every supported currency uses a 100-minor-unit storage scale. No FX conversion.
    public static function minorUnits(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    public static function amount(int $minor): string
    {
        return intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function cities(): array
    {
        return City::with('country')
            ->whereHas('country', fn ($query) => $query->whereIn('code', array_keys(self::FEATURED_CITIES)))
            ->where(function ($query) {
                foreach (self::FEATURED_CITIES as $code => $names) {
                    $query->orWhere(function ($countryQuery) use ($code, $names) {
                        $countryQuery->whereHas('country', fn ($query) => $query->where('code', $code))
                            ->whereIn('name', $names);
                    });
                }
            })
            ->orderBy('name')->get()->map(fn ($city) => [
            'id' => $city->id, 'name' => $city->name, 'country_id' => $city->country_id,
            'currencies' => self::allowed($city->country->code), 'defaultCurrency' => self::defaultCurrency($city->country->code),
            'phoneExample' => PhoneNumber::example($city->country->code),
        ])->all();
    }

    public static function countries(): array
    {
        return Country::orderByRaw(self::COUNTRY_ORDER)->orderBy('name')->get()->map(fn ($country) => [
            'id' => $country->id, 'name' => $country->name, 'region' => self::region($country->code),
            'currencies' => self::allowed($country->code), 'defaultCurrency' => self::defaultCurrency($country->code),
            'phoneExample' => PhoneNumber::example($country->code),
        ])->all();
    }

    public static function filterDefault(string $currency): int
    {
        return match ($currency) {
            'EUR', 'USD' => 15,
            'CAD' => 20,
            'AUD' => 25, // about the same as 15 € / $15
            default => 10000,
        };
    }

    /**
     * Default "max price" per currency for the browse filter: the usual default, raised to the highest published
     * price so that no public profile is hidden until the visitor lowers the limit themselves.
     *
     * @return array<string, int>
     */
    public static function filterLimits(): array
    {
        $highest = GoalkeeperProfile::publiclyVisible()->groupBy('currency')
            ->selectRaw('currency, MAX(price_cents) as highest')->pluck('highest', 'currency');

        return collect(self::CURRENCIES)->mapWithKeys(fn (string $currency) => [
            $currency => max(self::filterDefault($currency), (int) ceil(((int) ($highest[$currency] ?? 0)) / 100)),
        ])->all();
    }
}
