<?php

declare(strict_types=1);

namespace RobinsonRyan\Taxon\Tests\Fixtures\Definitions;

/**
 * An enum that names its own values. `Str::headline()` would call the second
 * case "Service Provider"; the enum says "Service provider", and the enum wins.
 */
enum LabelledEnum: string
{
    case SUPPLIER = 'supplier';

    case SERVICE_PROVIDER = 'service_provider';

    public function label(): string
    {
        return match ($this) {
            self::SUPPLIER => 'Supplier',
            self::SERVICE_PROVIDER => 'Service provider',
        };
    }
}
