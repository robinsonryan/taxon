<?php

declare(strict_types=1);

namespace RobinsonRyan\Taxon\Tests\Fixtures\Definitions;

use RobinsonRyan\Taxon\TagDefinition;

/**
 * A definition that answers `values()` from its own list rather than from the
 * tag tree — the shape a package uses when its vocabulary is fixed in code but
 * still wants tag storage.
 */
class FixedValuesDefinition extends TagDefinition
{
    public static string $slug = 'fixed-values';

    public static string $name = 'Fixed Values';

    public static bool $global = true;

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return ['part', 'service_provider'];
    }
}
