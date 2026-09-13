<?php

declare(strict_types=1);

namespace RobinsonRyan\Taxon\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;
use RobinsonRyan\Taxon\TagDefinition;

/**
 * Validates that a submitted value is one this definition holds.
 *
 * A definition already knows its own values, but until now nothing could ask it
 * that question from a rules array, so every request restated the list as
 * `in:draft,pending,approved` — a copy that goes stale the first time someone
 * adds a value through the admin. This rule asks the definition at validation
 * time instead, so a database-backed definition accepts what it holds *now*.
 */
final readonly class TaxonValue implements ValidationRule
{
    public function __construct(private string $definitionClass)
    {
        if (! is_a($definitionClass, TagDefinition::class, true)) {
            throw new InvalidArgumentException(
                sprintf('[%s] is not a tag definition — it does not extend [%s].', $definitionClass, TagDefinition::class),
            );
        }
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('validation.in')->translate();

            return;
        }

        if (! $this->definitionClass::isValidValue($value)) {
            $fail('validation.in')->translate();
        }
    }
}
