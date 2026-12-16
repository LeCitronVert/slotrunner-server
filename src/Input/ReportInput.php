<?php

namespace App\Input;

use App\Entity\Report;
use Symfony\Component\Validator\Constraints as Assert;

final class ReportInput
{
    public function __construct(
        #[Assert\Choice(choices: Report::KINDS)]
        public readonly string $kind = '',
        #[Assert\Uuid]
        #[Assert\NotBlank]
        public readonly string $id = '',
        #[Assert\Choice(choices: Report::REASONS)]
        public readonly string $reason = '',
    ) {
    }
}
