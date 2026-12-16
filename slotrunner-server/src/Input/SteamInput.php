<?php

namespace App\Input;

use Symfony\Component\Validator\Constraints as Assert;

final class SteamInput
{
    public function __construct(
        #[Assert\Length(min: 64, max: 5200)]
        #[Assert\Regex('/^(?:[0-9a-fA-F]{2})+$/D')]
        public readonly string $ticket = '',
    ) {
    }
}
