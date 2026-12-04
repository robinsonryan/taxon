<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use RobinsonRyan\Taxon\Rules\TaxonValue;
use RobinsonRyan\Taxon\Tests\Fixtures\Definitions\PriorityDefinition;
use RobinsonRyan\Taxon\Tests\Fixtures\Definitions\StatusDefinition;

/**
 * The rule that lets a request validate against a definition instead of
 * against a hand-copied `in:` list that goes stale the moment someone adds a
 * value.
 */
function taxonValidator(mixed $value, string $definition): Illuminate\Contracts\Validation\Validator
{
    return Validator::make(['choice' => $value], ['choice' => [new TaxonValue($definition)]]);
}

it('passes a value the definition holds', function (): void {
    expect(taxonValidator('approved', StatusDefinition::class)->passes())->toBeTrue();
});

it('fails a value the definition does not hold', function (): void {
    expect(taxonValidator('escalated', StatusDefinition::class)->passes())->toBeFalse();
});

it('names the value in the failure message', function (): void {
    $validator = taxonValidator('escalated', StatusDefinition::class);

    expect($validator->errors()->first('choice'))->toBe('The selected choice is invalid.');
});

it('fails anything that is not a string', function (): void {
    expect(taxonValidator(['approved'], StatusDefinition::class)->passes())->toBeFalse()
        ->and(taxonValidator(null, StatusDefinition::class)->passes())->toBeFalse();
});

it('accepts a value an administrator added after boot', function (): void {
    expect(taxonValidator('blocker', PriorityDefinition::class)->passes())->toBeTrue();

    PriorityDefinition::addValue('Trivial');

    expect(taxonValidator('blocker', PriorityDefinition::class)->passes())->toBeFalse()
        ->and(taxonValidator('trivial', PriorityDefinition::class)->passes())->toBeTrue();
});

it('refuses a class that is not a tag definition', function (): void {
    taxonValidator('approved', stdClass::class)->passes();
})->throws(InvalidArgumentException::class);
