<?php

namespace App\Input;

use Symfony\Component\Validator\Constraints as Assert;

final class SteamFriendsInput
{
    public function __construct(
        #[Assert\Count(max: 1000)]
        #[Assert\All([new Assert\Type('string'), new Assert\Regex('/^\d{17}$/D')])]
        public readonly array $ids = [],
    ) {
    }
}
