<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use RobinsonRyan\Taxon\Tests\Fixtures\Definitions\FixedValuesDefinition;
use RobinsonRyan\Taxon\Tests\Fixtures\Definitions\LabelledDefinition;
use RobinsonRyan\Taxon\Tests\Fixtures\Definitions\PipelineDefinition;
use RobinsonRyan\Taxon\Tests\Fixtures\Definitions\PriorityDefinition;
use RobinsonRyan\Taxon\Tests\Fixtures\Definitions\StatusDefinition;

/**
 * A definition knows its own values; until now it could not say what to call
 * them, so every consumer wrote its own `ucfirst(str_replace('_', ' ', ...))`.
 * `labels()` is that answer, given once.
 */
it('labels an enum-backed definition from the enum cases', function (): void {
    expect(StatusDefinition::labels())->toBe([
        'draft' => 'Draft',
        'pending' => 'Pending',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
    ]);
});

it('headlines a backing value that slugging would not survive', function (): void {
    expect(PipelineDefinition::labels())->toBe([
        'not_started' => 'Not Started',
        'in_progress' => 'In Progress',
        'shipped' => 'Shipped',
    ]);
});

it('prefers a label the enum supplies for itself', function (): void {
    expect(LabelledDefinition::labels())->toBe([
        'supplier' => 'Supplier',
        'service_provider' => 'Service provider',
    ]);
});

it('labels a database-backed definition from the value tags', function (): void {
    PriorityDefinition::addValue('Very Urgent', 'very-urgent');
    PriorityDefinition::addValue('Whenever');

    $labels = PriorityDefinition::labels();

    expect($labels)->toHaveCount(2)
        ->and($labels['very-urgent'])->toBe('Very Urgent')
        ->and($labels['whenever'])->toBe('Whenever');
});

it('gives a database-backed definition with no values an empty label map', function (): void {
    expect(PriorityDefinition::labels())->toBe([]);
});

it('answers with one entry per value it holds', function (): void {
    expect(array_keys(StatusDefinition::labels()))->toBe(StatusDefinition::values());
});

it('labels a definition that answers values() itself without touching the database', function (): void {
    DB::listen(function (): void {
        throw new RuntimeException('labels() queried the database for a fixed value list.');
    });

    expect(FixedValuesDefinition::labels())->toBe([
        'part' => 'Part',
        'service_provider' => 'Service Provider',
    ]);
});
