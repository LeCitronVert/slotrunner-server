<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function boot(): void
    {
        parent::boot();
        if ('prod' === $this->environment && 'change-me' === $this->getContainer()->getParameter('kernel.secret')) {
            throw new \LogicException('Set APP_SECRET in .env.local before running in production.');
        }
    }
}
