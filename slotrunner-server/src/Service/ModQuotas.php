<?php

namespace App\Service;

use App\Http\ApiError;

/** config/mods.yaml and MOD_DATA. */
final class ModQuotas
{
    public function __construct(private readonly array $mods, private readonly array $modDefaults, private readonly string $modDataMode, public readonly int $modPlayerBytes)
    {
    }

    /** @return array{keys: int, value_bytes: int, total_bytes: int} */
    public function for(string $mod): array
    {
        $own = $this->mods[$mod] ?? null;
        if (false === $own || 'off' === $this->modDataMode || (null === $own && 'open' !== $this->modDataMode)) {
            throw new ApiError('mod_refused', 403);
        }

        return (is_array($own) ? $own : []) + $this->modDefaults;
    }
}
