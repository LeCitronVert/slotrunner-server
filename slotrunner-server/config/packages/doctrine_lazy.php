<?php

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

// PHP 8.4 has lazy objects of its own, and Symfony 8 dropped the ones Doctrine uses on older versions.
return static function (ContainerConfigurator $container): void {
    $container->extension('doctrine', ['orm' => ['enable_native_lazy_objects' => \PHP_VERSION_ID >= 80400]]);
};
