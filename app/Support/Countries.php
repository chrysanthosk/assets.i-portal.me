<?php

namespace App\Support;

use App\Models\Asset;
use App\Support\Tax\CyprusRentalReturn;

/** Properties grouped by the country typed on them (free text, so spellings are joined). */
class Countries
{
    public const CYPRUS = 'Cyprus';

    public const NONE = 'No country set';

    public static function label(?string $country): string
    {
        $country = trim((string) $country);
        if ($country === '') {
            return self::NONE;
        }

        return CyprusRentalReturn::isCyprus($country) ? self::CYPRUS : mb_convert_case($country, MB_CASE_TITLE);
    }

    /** @return array<string, array<int, int>> property ids by country, Cyprus first and "No country set" last */
    public static function properties(): array
    {
        return Asset::query()->orderBy('id')->get(['id', 'country'])
            ->groupBy(fn (Asset $a) => self::label($a->country))
            ->map(fn ($assets) => $assets->pluck('id')->map(fn ($id) => (int) $id)->all())
            ->sortBy(fn ($ids, $label) => [$label === self::NONE ? 2 : ($label === self::CYPRUS ? 0 : 1), $label])
            ->all();
    }

    /**
     * Ticked by default: Cyprus, where the owner files, or everything when nothing is there.
     *
     * @param  array<int, string>  $available
     * @return array<int, string>
     */
    public static function default(array $available): array
    {
        return in_array(self::CYPRUS, $available, true) ? [self::CYPRUS] : $available;
    }
}
