<?php

namespace App\Input;

use Symfony\Component\Validator\Constraints as Assert;

final class MessageInput
{
    public function __construct(
        #[Assert\Length(min: 1, max: 600)]
        public readonly string $text = '',
    ) {
    }
}
