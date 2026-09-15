<?php

declare(strict_types=1);

use RobinsonRyan\Taxon\TaxonServiceProvider;

describe('Phase 1 Scaffolding', function (): void {
    it('can load the service provider', function (): void {
        expect(class_exists(TaxonServiceProvider::class))->toBeTrue();
    });

    it('can access taxon config', function (): void {
        expect(config('taxon.tables.tags'))->toBe('tags');
        expect(config('taxon.tables.taggables'))->toBe('taggables');
    });

    it('ships uuid7 as the default id_type', function (): void {
        // TestCase pins the runtime config to incrementing for the shared
        // fixture schema, so read the shipped file rather than the container.
        /** @var array<string, mixed> $shipped */
        $shipped = require __DIR__ . '/../../config/taxon.php';

        expect($shipped['id_type'])->toBe('uuid7');
    });
});
