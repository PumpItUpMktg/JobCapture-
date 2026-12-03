<?php

use App\Support\Database\LegacyMigrationAdopter;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/** @return list<string> */
function migrationList(string $name): array
{
    return (new ReflectionClassConstant(LegacyMigrationAdopter::class, $name))->getValue();
}

/** Rewrite the migrations table to look like a database built before the consolidation. */
function simulateLegacyDatabase(): void
{
    DB::table('migrations')->whereIn('migration', migrationList('CONSOLIDATED'))->delete();
    DB::table('migrations')->insert(array_map(
        fn (string $m): array => ['migration' => $m, 'batch' => 1],
        migrationList('LEGACY'),
    ));
}

test('every consolidated name in the command matches a migration file', function () {
    foreach (migrationList('CONSOLIDATED') as $m) {
        expect(database_path("migrations/{$m}.php"))->toBeFile();
    }
});

test('it swaps legacy rows for consolidated rows and leaves app data alone', function () {
    simulateLegacyDatabase();
    $tablesBefore = count(DB::getSchemaBuilder()->getTables());

    $this->artisan('jobcapture:adopt-consolidated-migrations')->assertSuccessful();

    $recorded = DB::table('migrations')->pluck('migration')->all();
    expect(array_intersect(migrationList('LEGACY'), $recorded))->toBeEmpty()
        ->and(array_diff(migrationList('CONSOLIDATED'), $recorded))->toBeEmpty()
        ->and(count(DB::getSchemaBuilder()->getTables()))->toBe($tablesBefore);
});

test('it is a no-op once adopted or on a database built from the consolidated files', function () {
    $before = DB::table('migrations')->orderBy('id')->pluck('migration')->all();

    $this->artisan('jobcapture:adopt-consolidated-migrations')->assertSuccessful();

    expect(DB::table('migrations')->orderBy('id')->pluck('migration')->all())->toBe($before);
});

test('it refuses when only part of the legacy history ran', function () {
    simulateLegacyDatabase();
    DB::table('migrations')->where('migration', migrationList('LEGACY')[5])->delete();

    $this->artisan('jobcapture:adopt-consolidated-migrations')->assertFailed();

    expect(DB::table('migrations')->whereIn('migration', migrationList('CONSOLIDATED'))->count())->toBe(0);
});

test('dry run changes nothing', function () {
    simulateLegacyDatabase();

    $this->artisan('jobcapture:adopt-consolidated-migrations', ['--dry-run' => true])->assertSuccessful();

    expect(DB::table('migrations')->whereIn('migration', migrationList('CONSOLIDATED'))->count())->toBe(0);
});

test('it adopts on its own when migrate starts, so deploys need no extra command', function () {
    simulateLegacyDatabase();

    Event::dispatch(new CommandStarting('migrate', new ArrayInput([]), new BufferedOutput));

    expect(array_diff(migrationList('CONSOLIDATED'), DB::table('migrations')->pluck('migration')->all()))->toBeEmpty();
});

test('migrate stops with a clear reason when the legacy history is partial', function () {
    simulateLegacyDatabase();
    DB::table('migrations')->where('migration', migrationList('LEGACY')[5])->delete();

    expect(fn () => Event::dispatch(new CommandStarting('migrate', new ArrayInput([]), new BufferedOutput)))
        ->toThrow(RuntimeException::class, 'Only part of the legacy history ran');
});
