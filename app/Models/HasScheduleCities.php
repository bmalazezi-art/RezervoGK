<?php

namespace App\Models;

/** A weekly day or an extra date: the first city is city_id, any others the goalkeeper can play in that day are also_city_ids. */
trait HasScheduleCities
{
    /** @return list<int> */
    public function cityIds(): array
    {
        return array_values(array_unique(array_map('intval', array_filter([$this->city_id, ...($this->also_city_ids ?? [])]))));
    }

    /**
     * The chosen cities that the profile still offers, in the profile's own order; without any, the primary city.
     *
     * @param  list<int>  $offered  primary city first
     * @return list<int>
     */
    public function offeredCityIds(array $offered): array
    {
        return array_values(array_intersect($offered, $this->cityIds())) ?: array_slice($offered, 0, 1);
    }

    /**
     * @param  list<int>  $cityIds
     * @return array{city_id: ?int, also_city_ids: ?list<int>}
     */
    public static function cityColumns(array $cityIds): array
    {
        return ['city_id' => $cityIds[0] ?? null, 'also_city_ids' => array_slice($cityIds, 1) ?: null];
    }
}
