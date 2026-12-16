<?php

namespace App\Input;

use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

final class ProfileInput
{
    /** One of the game's own ids, or "ws:{Workshop item id}:{game id}". */
    private const GAME = '/^(?:(?:ws:\d{1,20}:)?[a-z0-9_]{1,64})?$/D';

    public function __construct(
        #[Assert\Length(min: 1, max: 100)]
        public readonly string $name = '',
        #[Assert\Length(max: 1000)]
        public readonly string $bio = '',
        // A name of the game's pictures, or 32x32 palette indexes. Never an image file.
        #[Assert\Regex('/^(?:icon:[a-z0-9_]{1,64}|draw:[0-9a-f]{1024})$/D')]
        public readonly string $avatar = '',
        #[SerializedName('favourite_game'), Assert\Regex(self::GAME)]
        public readonly string $favouriteGame = '',
        #[SerializedName('hated_game'), Assert\Regex(self::GAME)]
        public readonly string $hatedGame = '',
        #[Assert\Range(min: 0, max: 1e18)]
        public readonly float $losses = 0,
        #[Assert\Count(max: 40)]
        #[Assert\All([new Assert\Type(['int', 'float']), new Assert\Range(min: -1e18, max: 1e18)])]
        public readonly array $stats = [],
    ) {
    }

    #[Assert\IsTrue]
    public function hasValidStatKeys(): bool
    {
        foreach (array_keys($this->stats) as $key) {
            if (!preg_match('/^[a-z][a-z0-9_]{0,63}$/D', (string) $key)) {
                return false;
            }
        }

        return true;
    }
}
