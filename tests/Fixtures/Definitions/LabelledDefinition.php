<?php

declare(strict_types=1);

namespace RobinsonRyan\Taxon\Tests\Fixtures\Definitions;

use RobinsonRyan\Taxon\TagDefinition;

/**
 * Backed by an enum that supplies its own labels.
 */
class LabelledDefinition extends TagDefinition
{
    public static string $slug = 'labelled';

    public static string $name = 'Labelled';

    public static bool $global = true;

    public static function enum(): string
    {
        return LabelledEnum::class;
    }
}
