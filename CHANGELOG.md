# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

> **Versioning note (2026-08-08).** This package was renumbered down to `0.x` to
> signal that its API is still settling. Tags were re-cut at the same commits:
> old `vN.m.p` became `v0.N.<ordinal-within-N>`. Under Composer, `^0.4.0` resolves
> to `>=0.4.0 <0.5.0`, so **every minor release may break** — which is the point.
> It will go to `1.0.0` when the consuming apps ship publicly.

## [0.7.0] - 2026-12-03

### Added
- **A definition can name its values.** `TagDefinition::labels()` returns what to
  call each value, keyed by the value: an enum case that exposes `label()` names
  itself, a database-backed value tag carries the name it was created with, and
  anything else falls back to the value in headline case. A definition that
  answers `values()` from its own list labels it without touching the database.
- **A rules array can validate against a definition.** `new Rules\TaxonValue(MyDefinition::class)`
  accepts exactly the values the definition holds at validation time, so a
  database-backed definition accepts a value an administrator added since the
  request was written. It fails with the framework's `validation.in` message.

### Upgrading
- Nothing to migrate. This is a minor release under caret-on-zero because
  `labels()` is a new public static method on `TagDefinition`: a subclass that
  already declares its own `labels()` with a different signature will no longer
  load. Rename or align that method before taking `^0.7.0`.

## [0.6.0] - 2026-09-15

### Changed
- **BREAKING: the shipped `id_type` default is now `uuid7`, not `incrementing`.** Every
  first-party consumer already sets `uuid7` explicitly, so none of them changes
  behaviour. A consumer that relied on the old default — publishing no config, or
  publishing it without touching `id_type` — and whose tables are bigint-keyed must
  now set `'id_type' => 'incrementing'` before its next `migrate`, or the tags tables
  come out uuid-keyed. Because `taggable_id_type` follows `id_type` when `null`, such
  a consumer would also see `taggables.taggable_id` become a `uuid` column and reject
  its integer model keys on insert. The rule this encodes: the database generates
  UUID7 keys by default, and integer keys are the opt-in


A defect-fix release for 0.5.0. If you are on 0.5.0 and you seed, take this one:
`composer require robinsonryan/taxon:^0.5.1`. No migration, no schema change, no
API change.

### Fixed

- **A quiet save dropped a pending tag assignment on the floor.** This is the
  0.5.0 defect, and it was the worse failure mode of the two: 0.4.1 threw a loud
  `QueryException` when a tag attribute was mass-assigned on an unsaved model,
  0.5.0 held the assignment and flushed it from a `saved` listener — and
  `saveQuietly()`, `createQuietly()` and `Model::withoutEvents()` suppress that
  event. The row persisted with **no pivot row and no error**. Seeders and
  observer-avoidance code are exactly where a quiet save lives, so this was
  silent data loss in the place most likely to hit it.

  `HasTags` now overrides `save()` and flushes after `parent::save()` returns,
  which every persistence entry point Eloquent offers funnels through. The
  `saved` listener stays, so on a loud save the flush still happens inside the
  model's save lifecycle where a consumer's own `saved` observer can see the
  tag; flushing clears the pending list first, so the second call is a no-op and
  the pivot is written exactly once.

  Two things to know about a trait that now defines `save()`. A model of your
  own that declares its own `save()` silently wins over the trait's and loses
  the backstop (loud saves still flush from the event) — call
  `flushPendingTagAttributes()` after `parent::save()` if you need it. And a
  second trait on the same model that also defines `save()` is now a fatal
  collision where it used to compose; resolve it with `insteadof`.

- **A pending assignment was invisible to reads until the save.**
  `factory()->make(['status' => 'pending'])->status` returned `null`, as did any
  validation between `fill()` and `save()`, because `getAttribute()` queried a
  pivot that cannot exist yet. A tag attribute on an unsaved model now reads
  back the held value, spelled the way the save is going to spell it:
  `Str::slug()` of a string, an enum's backing value verbatim, and promoted to
  the definition's enum case where the definition names one — so the read agrees
  before and after `save()`. A model that has never been assigned the attribute
  still reads `null`.

- **The `uuidv7()` capability probe cached one answer per process.**
  `SchemaSupport::supportsUuidV7()` cached against whichever connection asked
  first, so a process migrating several connections in sequence — a tenancy loop
  over a mixed fleet — inherited the first answer. The cache is keyed by
  connection name now.

### Documentation

- **Corrected a false rationale recorded in four places.** `SchemaSupport`, the
  `add_default_uuidv7_to_taxon_ids` migration, this changelog's 0.5.0 entry and
  `CLAUDE.md` all said `attach()` writes the pivot "through the query builder,
  never through a model". It does not: `tags()` sets `->using(Taggable::class)`,
  so `attach()` takes the framework's `attachUsingCustomClass` branch and saves
  pivot **models** — a `Taggable::creating` listener fires, and a test now
  asserts that it does. The column default is still required in `uuid7` mode;
  the reason is that nothing in this package generates a key, not that no model
  is involved. Nothing shipped changes — but a maintainer reasoning from "no
  model events on pivot writes" would build something broken.

### Tests

- `tests/Feature/SeedingWorkflowTest.php` runs a consumer-shaped seeder through
  `db:seed` in the four shapes a seeder actually uses — `create()`,
  `saveQuietly()`, a factory batch, and `make()` then `save()` — and asserts a
  pivot row for every seeded model. The quiet-save case is the one that would
  have caught the defect above.
- Quiet-save and pre-save-read coverage in `MagicAttributesTest`, the
  per-connection probe and the pivot-model proof in `SchemaSupportTest`, and
  `make()` / `createQuietly()` cases in `Uuid7DatabaseGeneratedKeysTest` for
  uuid7 mode.

## [0.5.0] - 2026-08-17

> **Read this before upgrading.** In `uuid7` mode this release stops generating
> primary keys in PHP and lets PostgreSQL generate them, which is a breaking
> change for anyone whose `tags.id` and `taggables.id` columns do not already
> carry a `uuidv7()` default. **Take this release and run the new migration in
> the same deploy.** Skip the migration and the next tag or tag assignment fails
> with a not-null violation on `id`.
>
> Installs running the shipped default (`id_type => incrementing`) are unaffected
> by the key change and need nothing. The migration is a no-op for them.
>
> This is why it is a minor rather than a patch: under Composer's caret-on-zero
> rule a `^0.4.0` consumer would have taken a patch silently, and found out at
> the next insert.

### Upgrading

1. `composer require robinsonryan/taxon:^0.5.0`
2. `php artisan vendor:publish --tag=taxon-migrations --force` — this brings in
   `add_default_uuidv7_to_taxon_ids`, and refreshes the create migration for
   anyone installing fresh.
3. `php artisan migrate`

The new migration adds `default uuidv7()` to `tags.id` and `taggables.id` where
they are uuid columns and the connection has the function. It is a plain
`SET DEFAULT`, so running it twice is the same as running it once, and it leaves
a bigint install alone.

Requires **PostgreSQL 18 or later** in `uuid7` mode — `uuidv7()` is a PostgreSQL
18 built-in, and it is now the only thing generating these keys.

### Breaking

- **Taxon no longer generates UUID7 keys in PHP.** `ConfiguresIdentifiers`
  registered a `creating` hook calling `Str::uuid7()`, so the `uuidv7()` column
  default a consumer's schema carried had never once fired. The database
  generates the key now, and the migration above is what guarantees there is
  something to generate it.
- **`getIncrementing()` returns `true` in `uuid7` mode**, where it used to return
  `false`. This reads oddly beside a UUID and is deliberate: in Eloquent
  `$incrementing` means "the database assigns the key on insert", which is
  exactly what a column default does. It is what makes the INSERT compile with
  PostgreSQL's `returning "id"` clause so the generated key is read back — with
  it false, `create()` hands you a model with a null key. Anything asserting
  `getIncrementing() === false` for uuid7 tags needs updating.
- **The key type is read once, when a model is constructed**, rather than on
  every `getIncrementing()` / `getKeyType()` call. Changing `taxon.id_type` at
  runtime no longer affects models that already exist in memory. Configuration
  set at boot, which is every real installation, is unaffected.

### Fixed

- **A tag attribute assigned before the model existed took the write down with
  it.** `setAttribute()` routed a declared tag attribute straight into a
  `taggables` pivot write, and a pivot row needs the model's key. During mass
  assignment — a factory `definition()`, `Model::create()`, any `fill()` on a new
  instance — `fill()` runs before the INSERT, so the key was null and the write
  failed on a not-null `taggable_id`. Naming a tag attribute in a factory was
  therefore impossible.

  An assignment on an **unsaved** model is now held and written on `saved`. On a
  model that already exists nothing changes: it still writes straight through,
  immediately, without a `save()` — the long-standing behaviour, surprising or
  not.

  This was never about the id strategy. The key is null during `fill()` whichever
  end generates it, so bigint installs hit it too.

- **`taggables.id` had nothing to generate it in `uuid7` mode.** The create
  migration declared both key columns without a database default, and nothing
  in the package mints a pivot key. Both columns now get the default, applied
  through `Support\SchemaSupport`, which probes the connection first so the
  migration still runs on SQLite, MySQL and PostgreSQL below 18.

  *(Corrected in 0.5.1: this entry originally said `attach()` writes the pivot
  "through the query builder, never through a model". It does not — `tags()`
  sets `->using(Taggable::class)`, so `attach()` saves pivot models. The default
  is still required; the reason is that no model generates a key, not that no
  model is involved.)*

### Added

- `RobinsonRyan\Taxon\Support\SchemaSupport` — `uuidPrimary()` and
  `supportsUuidV7()`, the driver-aware helpers the migrations use.
- Test coverage for `uuid7` mode through Eloquent, on PostgreSQL, which the suite
  had never had: the whole branch was previously exercised only at the catalog
  level, through the query builder.

## [0.4.1] - 2026-08-16

### Fixed
- **Query scopes could not see a tag stored under an underscore.** Writes and
  reads had never agreed on a spelling: `TagDefinition::valueTag()` stores an
  enum's backing value verbatim (`in_progress`), while every read path ran the
  caller's value through `Str::slug()` and looked for `in-progress`. Any
  enum-backed status whose backing value contains an underscore was therefore
  unfindable — `withTagIn()`, `hasTagAs()` and their siblings simply returned
  nothing, with no error to say why. The same mismatch hid a category whose
  definition `$slug` is underscored, since `TagDefinition::tag()` stores that
  verbatim too.

  The read paths now match a value against **every spelling it could have been
  stored under** — the value as given, its slug, and that slug re-underscored —
  with `whereIn`/`in_array` rather than `=`. Affected: `hasTag()`, `hasAnyTag()`,
  `hasAllTags()`, `hasTagIn()`, `hasAnyTagIn()`, `hasAllTagsIn()`, `hasTagAs()`,
  `tagsIn()` (and `getTagIn()`/`getTagValueIn()` through it), `withTag()`,
  `withAnyTag()`, `withAllTags()`, `withoutTag()`, `withTagIn()`,
  `withAnyTagIn()`, `withoutTagIn()`, `untag()`, `removeTag()` and
  `removeTagsIn()`.

  **What gets stored is unchanged.** `valueTag()`, `tag()` and the string API
  still mint one canonical slug apiece, because `Enum::from($tag->slug)` depends
  on the backing value surviving the round trip. This is a widening of the read
  side only.

  Two consequences worth naming: `withoutTag()` / `withoutTagIn()` now *exclude*
  the alternate spellings too, which is the point — they are the complement of
  `withTag()` and used to disagree with it; and `removeTag()` now clears every
  matching spelling rather than one arbitrary row, so a stray duplicate can no
  longer swallow a removal.

## [0.4.0] - 2026-08-09

### Added
- **The transition contract is real API on `TagDefinition`.** `transitions()`,
  `default()`, `canTransition()` and `availableTransitions()` used to exist only as
  a convention copied out of a test fixture, with `HasTags::transitionTo()`
  duck-typing for `canTransition` via `method_exists()`. They are now inherited
  methods:
  - `transitions(): ?array` — the state machine, keyed by source state *value*,
    with enum cases or strings as targets. `null` means "no state machine declared".
  - `default(): string|BackedEnum|null` — the state a model may enter first, used
    when it holds no value yet. `null` lets any valid value be the first.
  - `canTransition(Model $model, string|BackedEnum|null $from, string|BackedEnum $to, mixed $user = null): bool`
    — answers from the map by default. Override it and call `parent::` first for
    rules the map cannot express (permissions, model state).
  - `availableTransitions(Model $model, mixed $user = null): array` — the map's
    successors of the current state, filtered through `canTransition()`.
  - `guardsTransitions(): bool` and `normalizeState(string|BackedEnum): string`
    are the two supporting statics: the first is how `transitionTo()` knows a
    guard exists, the second is how an enum case, its backing value and a
    human-typed label are treated as one state.
- **`UnguardedTransitionException`.** `transitionTo()` throws it when the
  definition declares no guard at all, rather than silently writing the value.
- **Tag trees at arbitrary depth**, on the `Tag` model:
  - `path(): string` — the `/`-joined slugs from the root down.
  - `Tag::resolvePath(string $path, ?string $tenantId = null): ?static` — the tag
    at a slug path, walked from a root down, tenant-scoped (a null tenant matches
    tags with no tenant; it is not a wildcard). One query per segment.
  - `ancestors(): Collection` (root first) and `descendants(): Collection`
    (nearest level first) — a recursive CTE for the ids plus one query to hydrate,
    so two queries whatever the depth or subtree size.
  - `moveTo(?Tag $newParent): static` — re-parent, or promote to a root with null.
  - `CircularTagHierarchyException` (the move would put a tag inside its own
    subtree — valid rows the database will happily store, and every later ancestor
    walk hangs on them) and `DuplicateTagSlugException` (the destination already
    holds that slug for that tenant; raised from a pre-check so the caller gets a
    domain error instead of a `QueryException` that also aborts their PostgreSQL
    transaction).

  The category API in `HasTags` is untouched and stays two levels deep — a
  category and its values. Trees are for working with `Tag` directly. The boundary
  is documented in `docs/trees.md`.

### Fixed
- **`tags_unique_slug_parent_tenant` now enforces something.** It was a fluent
  composite unique over `(slug, parent_id, tenant_id)`; both trailing columns carry
  "none" as NULL, and NULLs are distinct in a unique index on every driver, so it
  rejected nothing for a **root** tag (`parent_id IS NULL`) or a **global** tag
  (`tenant_id IS NULL`) — with tenancy off by default, that is every tag in most
  installations. New migration
  `2024_01_03_000000_harden_tags_unique_index_against_nulls.php` rebuilds it over
  `COALESCE` expressions, mirroring what this package already shipped for
  `taggables`. `parent_id` holds keys, so it is cast to text first, per driver.
- **`tags.parent_id` is indexed.** Every child, ancestor and descendant lookup
  filters on it; the old composite led with `slug`, and a foreign key is not an
  index on PostgreSQL. Same migration.
- `tests/Feature/TenantScopingTest.php::"it global child tags are unique within
  parent"` now asserts the guarantee its name always claimed. Its body previously
  only checked two columns on one child — it would have failed on the old schema.
- **A definition's *first* state can no longer be one its map never mentions.**
  With a `transitions()` map and no `default()`, the guard deferred to
  `isValidValue()`; a database-backed definition has no value tags until
  something is written, so `values()` was empty, empty means "everything is
  valid", and the first `transitionTo()` could write a typo'd state the machine
  had no rules for — permanently wedging the model, since nothing transitions
  out of an undeclared state. The initial state is now checked against the map's
  own vocabulary. `TagDefinition::declaredStates()` exposes that vocabulary —
  every state the map mentions, as a key or as a target — and
  `declaresState(string|BackedEnum)` tests membership however the state is spelled.
- **A `transitions()` map's own keys are read through `normalizeState()`**, the
  way its targets always were. `'In Progress' => ['done']` used to declare a state
  nothing could ever leave: the lookup key was normalized, the map's keys were
  not, so every declared move out of it was refused. Keys are matched on their
  stored value first and their normalized form second, so a backing value that
  slugging would change (`'in_progress'`) still finds its own row.
- **A map-declared state is a valid value, tag or no tag.** A database-backed
  definition's `values()` now returns the category's children *plus* the states
  its map declares. Without that, such a definition could not make its second
  move — the first write creates the only child there is, and `isValidValue()`
  rejected every other state in the map. Definitions carrying
  `values() = array_keys(transitions())` as a workaround can drop it; keeping it
  is harmless but also makes the definition's values immutable.
- **`moveTo()` no longer grafts a tag into another tenant's tree**, raising the
  new `CrossTenantTagMoveException` instead. A subtree belongs to one tenant and
  every other write path propagates the parent's tenant down; `moveTo()` was the
  one API that could break it, and the result was not recoverable — the subtree
  walks filter on `parent_id` alone, so the destination tenant's `descendants()`
  returned the foreign tag, and `resolvePath()`, which requires every segment to
  share one tenant, could address it from neither side. Tenants are compared the
  way the unique index compares them: NULL and `''` are both "no tenant", and "no
  tenant" is its own space, so a tenant-less tag may not be grafted under a
  tenant's parent either. Promoting a tag to a root (`moveTo(null)`) is
  unaffected.
- **`moveTo()`'s cycle check is no longer check-then-write.** The move now runs
  in a transaction that first takes a row lock on the tag, on the destination and
  on everything above the destination — in primary-key order, so moves queue
  rather than deadlock — and re-reads the ancestry only after the locks are held.
  Two concurrent requests, one moving X under Y and the other Y under X, both saw
  no cycle and both committed; the cycle they made together was one no ancestor
  walk could get out of. The second request now blocks, sees the first move, and
  raises `CircularTagHierarchyException`.
- **`ancestors()` and `descendants()` are bounded.** A recursive CTE over an
  adjacency list has no natural stopping point, so a cycle written around
  `moveTo()` — a raw `UPDATE`, an import — made the walks spin until something
  killed the statement, holding a connection while they did (killing the *client*
  does not stop the query). Both walks now follow at most
  `config('taxon.max_tree_depth')` edges, **new and defaulting to 64**, and raise
  the new `TagDepthExceededException` past that. They probe one level beyond the
  limit, so a tree that is exactly that deep is not mistaken for one that is too
  deep. Consumers with a published config file should add the key, or accept the
  64 the code falls back to.
- **The uniqueness migration refuses an unsupported driver before it changes
  anything.** Its `'mysql', 'mariadb'` cast arm implied MariaDB worked; it does
  not, at any version — the index is unique over `COALESCE()` expressions, which
  needs functional key parts, and MariaDB has none. The failure landed on
  `CREATE UNIQUE INDEX`, *after* the old constraint had been dropped and the
  de-duplication had run, leaving the table with no uniqueness at all and a
  half-applied migration. `up()` now stops first, with a message naming the
  driver and the reason. MySQL below 8.0.13 (which is where functional key parts
  arrived) and any driver the package has never been run against are turned away
  the same way. `docs/installation.md` says so plainly.

### Breaking
- **`transitionTo()` throws `UnguardedTransitionException`** where it used to fall
  through to an unguarded `setTagAs()`. Any definition without a `transitions()`
  map and without a `canTransition()` override must be written with `setTagAs()`.
  This is the point of the change: a renamed or misspelled guard used to disable
  every check with no error.
- **`transitionTo()`'s `$to` widened** from `BackedEnum` to `string|BackedEnum`.
  Existing enum call sites are unaffected.
- **`InvalidTransitionException::$from` and `::$to` widened** to
  `string|BackedEnum|null` and `string|BackedEnum`. A string source state used to
  be discarded to `null` before the exception was constructed, so a database-backed
  definition could not report what it had refused.
- **Definitions that already declared the convention methods must widen their
  signatures** to the base ones — PHP rejects a narrower parameter type
  (`?StatusEnum $from`, `TestModel $model`). Narrow inside the body instead; see
  `docs/tag-definitions.md`.
- **Consumers must re-publish migrations** (`--tag=taxon-migrations`) to pick up
  the uniqueness fix. It de-duplicates before creating the index, so a database
  already holding duplicates migrates rather than failing: each group collapses
  onto its lowest id — the oldest row under either key type — after that group's
  pivot rows and child tags are moved onto the survivor. Only a pivot row whose
  survivor already holds an identical one is dropped. Writes that used to produce
  duplicate root or global tags now raise a `QueryException`.

### Changed
- **The test suite runs on real PostgreSQL**, not SQLite `:memory:`. It uses the DDEV
  `db` service in a database of its own (`testing`), created by a `post-start` hook,
  with every connection value overridable via `TAXON_TEST_DB_*`. SQLite collapses
  `uuid`, `bigint` and `varchar` into one loose affinity, so it could not see the
  column-type bug fixed in 0.3.0 — and could not have caught the next one either.
  Contributor-facing only; no packaged code changed, and all 125 tests pass unmodified.
  The suite now uses `RefreshDatabase` (migrations once, a transaction per test) and
  the fixture consumer tables moved from inline `Schema::create()` calls in `TestCase`
  into `tests/Fixtures/database/migrations/`.

## [0.3.0] - 2026-08-08

### Added
- **`taxon.taggable_id_type` config key** (default `null`). `id_type` governs Taxon's
  own primary keys; `taggables.taggable_id` holds the *host application's* keys, and
  the two need not match. `null` means "follow `id_type`", so no existing consumer
  sees a change — set it only for a mixed app (UUID7 tags over integer-keyed models,
  or the reverse), which previously had no correct configuration at all.
- **First PostgreSQL-backed test** (`tests/Feature/PostgresTaggableIdTypeTest.php`).
  Column *types* are unfalsifiable on SQLite — `uuid`, `bigint` and `varchar` all
  collapse to the same loose affinity — which is how the bug below shipped. This
  file runs the published migrations against the DDEV Postgres service and reads
  `information_schema` directly. It skips, loudly, where no Postgres is reachable.

### Fixed
- **`taggables.taggable_id` is no longer a `uuid` column when `id_type` is
  `incrementing`.** The migration branched on `id_type` for every key column except
  the polymorphic one, where it called `uuidMorphs('taggable')` unconditionally. With
  the shipped default on PostgreSQL that produced a real `uuid` column, so tagging any
  integer-keyed model failed on insert (`invalid input syntax for type uuid`). It now
  emits `morphs()` or `uuidMorphs()` per `taggable_id_type`.

  A consumer running `id_type => 'uuid7'` is unaffected — the emitted schema is byte
  for byte what it was.

  **Existing consumers on the default `incrementing`:** migrations are published, so
  your copy in `database/migrations/` is untouched by this release. Re-publish it
  (`--tag=taxon-migrations --force`) for a fresh install, or, if the broken table is
  already live on PostgreSQL, write a migration altering `taggable_id` to `bigint`.
  On MySQL or SQLite nothing is required: `uuidMorphs` degraded to a string column
  there and integer keys were being stored without complaint.
- **The `uuid7` migration branch could not run on PostgreSQL at all.**
  `$table->uuid('id')->primary()` compiles the primary key into a command emitted
  *after* the self-referencing `parent_id` foreign key, and PostgreSQL rejects a
  foreign key whose target carries no unique constraint yet ("there is no unique
  constraint matching given keys for referenced table"). The `tags` migration now
  declares `$table->primary('id')` as its own statement, ahead of the foreign key.
  SQLite hid this by folding foreign keys into the create statement.

### Changed
- **Dropped Laravel 11 support — BREAKING for any consumer pinned to Laravel 11.**
  `illuminate/contracts`, `illuminate/database` and `illuminate/support` narrow from
  `^11.0|^12.0|^13.0` to `^12.0|^13.0`, and `orchestra/testbench` from
  `^9.0|^10.0|^11.0` to `^10.0|^11.0` (Testbench 9 *is* the Laravel 11 harness, so
  leaving it declared a test matrix that can no longer resolve).

  Laravel 11 was advertised but structurally untestable, and had never been verified
  against a single test run. The package requires `pestphp/pest ^4.0`, Pest 4 requires
  PHPUnit 12, and Testbench 9 caps at PHPUnit 11 — so Composer could never assemble a
  Laravel 11 install here. The `^11.0` was a compatibility promise nobody could keep;
  removing it makes the declared support match what the suite actually exercises.

  No runtime code changed. A consumer already on Laravel 12 or 13 is unaffected.

## [0.2.1] - 2026-08-08

Tooling and type-annotation release. **No runtime behaviour changed** — the only
`src/` edit since 0.2.0 is a docblock, so this is a safe drop-in for any 0.2.0
consumer.

### Added
- `composer quality` now gates Rector (`@refactor:check`) alongside Pint, PHPStan and Pest.

### Changed
- **Lowered the PHP floor from `^8.3` to `^8.2`.** This widens the supported range —
  no consumer that worked before stops working. The code was already 8.2-clean
  (verified by PHPStan `phpVersion: 80200`).
- PHPStan now analyses `tests/Fixtures` in addition to `src`, at level 8 with **no
  `ignoreErrors` entries at all** (the previous blanket `missingType.iterableValue`
  suppression was removed and the eight underlying findings fixed).

### Fixed
- `Tag::addChildren()` now documents its `array<int, string>` parameter type.
  Docblock only — no signature change.
