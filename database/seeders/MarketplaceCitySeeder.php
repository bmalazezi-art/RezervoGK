<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MarketplaceCitySeeder extends Seeder
{
    /**
     * Most popular marketplace cities. Kosovo and Albania use Albanian spellings;
     * North Macedonia uses Latin-script names; Montenegro uses Albanian spellings. The Netherlands and the United States start with the cities
     * people asked for through the "your country isn't here yet?" form.
     *
     * @return array<string, list<string>>
     */
    public static function locations(): array
    {
        return [
            'XK' => [
                'Prishtinë', 'Prizren', 'Pejë', 'Ferizaj', 'Gjilan', 'Gjakovë', 'Mitrovicë', 'Vushtrri',
                'Suharekë', 'Rahovec', 'Podujevë', 'Lipjan', 'Drenas', 'Fushë Kosovë', 'Skënderaj', 'Malishevë', 'Viti', 'Deçan', 'Istog', 'Klinë', 'Kamenicë', 'Kaçanik',
            ],
            'AL' => [
                'Tiranë', 'Durrës', 'Shkodër', 'Elbasan', 'Vlorë', 'Fier', 'Korçë', 'Berat', 'Lushnjë',
                'Lezhë', 'Kamëz', 'Kavajë',
            ],
            'MK' => [
                'Shkup', 'Tetovo', 'Bitola', 'Kumanovo', 'Prilep', 'Ohrid', 'Gostivar', 'Struga', 'Veles',
                'Štip', 'Kičevo', 'Strumica',
            ],
            'ME' => ['Podgoricë', 'Ulqin', 'Tivar', 'Tuz', 'Plavë', 'Budva'],
            'NL' => ['Amsterdam', 'Rotterdam', 'Bussum'],
            'US' => ['New York', 'Bridgeport', 'Salt Lake City', 'Portland', 'Boston', 'Brownsville', 'Atlanta', 'San Diego'],
            'AU' => ['Sydney', 'Melbourne', 'Brisbane', 'Perth', 'Adelaide'],
            'CA' => ['Toronto', 'Montreal', 'Vancouver', 'Calgary', 'Ottawa'],
            'DE' => ['Berlin', 'München', 'Hamburg', 'Frankfurt', 'Stuttgart', 'Dortmund', 'Düsseldorf', 'Bielefeld', 'Gütersloh'],
            'AT' => ['Wien', 'Graz', 'Linz', 'Salzburg', 'Innsbruck'],
            'FR' => ['Paris', 'Lyon', 'Marseille', 'Toulouse', 'Strasbourg'],
        ];
    }

    public function run(): void
    {
        $now = now();
        DB::table('countries')->insertOrIgnore([
            ['code' => 'XK', 'name' => 'Kosovë', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'AL', 'name' => 'Shqipëri', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'MK', 'name' => 'Maqedoni e Veriut', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'ME', 'name' => 'Mali i Zi', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'NL', 'name' => 'Holandë', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'US', 'name' => 'SHBA', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'AU', 'name' => 'Australi', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'CA', 'name' => 'Kanada', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'DE', 'name' => 'Gjermani', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'AT', 'name' => 'Austri', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'FR', 'name' => 'Francë', 'created_at' => $now, 'updated_at' => $now],
        ]);
        $countries = DB::table('countries')->whereIn('code', array_keys(self::locations()))->pluck('id', 'code');

        if ($countries->count() !== count(self::locations())) {
            throw new RuntimeException('Create the supported marketplace countries before loading their locations.');
        }

        $rows = [];

        foreach (self::locations() as $countryCode => $names) {
            foreach ($names as $name) {
                $rows[] = [
                    'country_id' => $countries[$countryCode],
                    'name' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::table('cities')->insertOrIgnore($rows);
    }
}
