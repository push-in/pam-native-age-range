<?php

declare(strict_types=1);

namespace Pam\AgeRange;

use Pam\Native\Plugin\PluginProvider;

/** Nothing to register: the plugin is the `age-range` native module and the AgeRange facade. */
final class AgeRangePluginProvider implements PluginProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
    }
}
