<?php

namespace App\Services\Import\Clubs;

use App\Enums\ClubImportError;
use App\Enums\ClubStatus;
use App\Enums\DataImportRowAction;
use App\Enums\DataImportRowResult;
use App\Models\Club;
use App\Models\DataImportRow;
use App\Support\SpreadsheetText;
use Illuminate\Database\DeadlockException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Decides what each row of a club file does, and writes it. New clubs arrive as
 * drafts; existing clubs only change where the file has a value.
 */
class ClubImporter
{
    private const MATCHED_BY_ID = 'id';

    private const MATCHED_BY_NAME = 'name';

    public function __construct(private readonly ClubRowNormalizer $normalizer) {}

    /**
     * An index of every club a row could be about, as the database is now.
     */
    public function matcher(): ClubMatcher
    {
        return new ClubMatcher(
            (array) config('maison.club_import.city_aliases'),
            Club::query()->without('translations')->where('status', '!=', ClubStatus::Merged)->lazyById(),
        );
    }

    /**
     * The preview: nothing is written to the clubs.
     *
     * @param  array<int, array<string, string>>  $rows  Cells keyed by line number.
     * @param  array<int, list<string>>  $broken  Unusable columns keyed by line number.
     * @return list<array{
     *     line_number: int,
     *     action: DataImportRowAction,
     *     result: DataImportRowResult,
     *     record_id: int|null,
     *     payload: array<string, mixed>,
     *     meta: array<string, mixed>,
     *     errors: list<array{code: string, parameters: array<string, string|int>}>
     * }>
     */
    public function analyze(array $rows, array $broken = []): array
    {
        $matcher = $this->matcher();
        $seen = [];
        $analysis = [];

        foreach ($rows as $line => $cells) {
            $analysis[] = $this->analyzeRow($line, $cells, $broken[$line] ?? [], $matcher, $seen);
        }

        return $analysis;
    }

    /**
     * Write one previewed row. The clubs may have changed since the preview, so
     * the match is made again.
     */
    public function apply(DataImportRow $row, ClubMatcher $matcher): void
    {
        $values = $row->payload;
        $matchedBy = $row->meta['matched_by'] ?? self::MATCHED_BY_NAME;
        $club = null;

        if ($matchedBy === self::MATCHED_BY_ID) {
            $club = $matcher->find((int) $row->record_id);

            if ($club === null) {
                $this->fail($row, ClubImportError::RecordMissing);

                return;
            }
        } else {
            $matches = $matcher->matching((string) $values['name'], (string) $values['city']);

            if (count($matches) > 1) {
                $this->fail($row, ClubImportError::AmbiguousMatch);

                return;
            }

            $club = $matches[0] ?? null;
        }

        if ($club === null && empty($values['sports'])) {
            $this->fail($row, ClubImportError::SportRequired);

            return;
        }

        try {
            // A savepoint: one bad row does not undo the rows around it.
            [$club, $result] = DB::transaction(function () use ($club, $values, $matchedBy): array {
                if ($club === null) {
                    return [$this->create($values), DataImportRowResult::Created];
                }

                $changes = $this->changes($club, $values, $matchedBy);

                if ($changes === []) {
                    return [$club, DataImportRowResult::Skipped];
                }

                $club->update($changes);

                return [$club, DataImportRowResult::Updated];
            });
        } catch (DeadlockException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            $this->fail($row, ClubImportError::WriteFailed);

            return;
        }

        $matcher->add($club);
        $row->update(['result' => $result, 'record_id' => $club->id]);
    }

    /**
     * @param  array<string, string>  $cells
     * @param  list<string>  $broken
     * @param  array<string, int>  $seen  Club keys of earlier lines => line number.
     * @return array<string, mixed>
     */
    private function analyzeRow(int $line, array $cells, array $broken, ClubMatcher $matcher, array &$seen): array
    {
        $text = fn (string $column): string => trim(SpreadsheetText::unescape($cells[$column] ?? ''));
        $id = $text('id');
        $name = $text('name');
        $city = $text('city');
        $club = null;
        $errors = [];

        if ($id !== '') {
            if (! ctype_digit($id)) {
                $errors[] = $this->error(ClubImportError::IdInvalid);
            } elseif (($club = $matcher->find((int) $id)) === null) {
                $errors[] = $this->error(ClubImportError::UnknownId);
            } elseif (! $matcher->identifies($club, $name, $city)) {
                $errors[] = $this->error(ClubImportError::IdMismatch);
            } else {
                // Cells left as exported stay as stored, whatever today's rules say about them.
                $stored = ClubSheetColumns::values($club);
                $cells = array_filter(
                    $cells,
                    fn (string $cell, string $column): bool => str_replace("\r\n", "\n", trim(SpreadsheetText::unescape($cell))) !== ($stored[$column] ?? ''),
                    ARRAY_FILTER_USE_BOTH,
                );
            }
        }

        ['values' => $values, 'errors' => $invalid, 'warnings' => $warnings] = $this->normalizer->normalize($cells, $broken);
        $errors = [...$errors, ...$invalid];

        if ($errors === [] && $id === '') {
            if (! isset($values['name'])) {
                $errors[] = $this->error(ClubImportError::NameRequired);
            }

            if (! isset($values['city'])) {
                $errors[] = $this->error(ClubImportError::CityRequired);
            }

            if ($errors === []) {
                $matches = $matcher->matching($values['name'], $values['city']);
                $club = $matches[0] ?? null;

                if (count($matches) > 1) {
                    $errors[] = $this->error(ClubImportError::AmbiguousMatch);
                } elseif ($club === null && ! isset($values['sports'])) {
                    $errors[] = $this->error(ClubImportError::SportRequired);
                }
            }
        }

        $matchedBy = $id === '' ? self::MATCHED_BY_NAME : self::MATCHED_BY_ID;
        $changes = $errors === [] && $club !== null ? $this->changes($club, $values, $matchedBy) : [];

        if ($errors === []) {
            $keys = $club === null ? [] : ['id:'.$club->id];

            // An id row only claims a name when it gives the club a new one; two
            // clubs that already share a name must survive an export and re-import.
            if ($id === '' || isset($values['name']) || isset($values['city'])) {
                $keys[] = $matcher->key($values['name'] ?? (string) $club?->name, $values['city'] ?? (string) $club?->city);
            }

            $earlier = null;

            // Looked up one by one: comparing whole arrays gets slow on long files.
            foreach ($keys as $key) {
                $earlier ??= $seen[$key] ?? null;
            }

            if ($earlier !== null) {
                $errors[] = $this->error(ClubImportError::DuplicateInFile, ['line' => $earlier]);
            } else {
                foreach ($keys as $key) {
                    $seen[$key] = $line;
                }
            }
        }

        $action = match (true) {
            $errors !== [] => DataImportRowAction::Error,
            $club === null => DataImportRowAction::Create,
            $changes === [] => DataImportRowAction::Unchanged,
            default => DataImportRowAction::Update,
        };

        return [
            'line_number' => $line,
            'action' => $action,
            'result' => in_array($action, [DataImportRowAction::Create, DataImportRowAction::Update], true)
                ? DataImportRowResult::Pending
                : DataImportRowResult::Skipped,
            'record_id' => $club?->id,
            'payload' => $values,
            'meta' => [
                'name' => $name !== '' ? $name : (string) $club?->name,
                'city' => $city !== '' ? $city : (string) $club?->city,
                'matched_by' => $matchedBy,
                'changes' => array_keys($changes),
                // Changes to a published club are visible to members straight away.
                'live' => $action === DataImportRowAction::Update && $club?->isApproved() === true,
                'warnings' => $warnings,
            ],
            'errors' => $errors,
        ];
    }

    /**
     * The attributes the row would change. A club found by name keeps the
     * spelling of its name and city, which public pages translate.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function changes(Club $club, array $values, string $matchedBy): array
    {
        $changes = [];

        foreach ($values as $attribute => $value) {
            if ($matchedBy === self::MATCHED_BY_NAME && in_array($attribute, ['name', 'city'], true)) {
                continue;
            }

            $current = $club->getAttribute($attribute);

            $same = $attribute === 'sports'
                ? array_diff((array) $current, $value) === [] && array_diff($value, (array) $current) === []
                : str_replace("\r\n", "\n", (string) $current) === (string) $value;

            if (! $same) {
                $changes[$attribute] = $value;
            }
        }

        return $changes;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function create(array $values): Club
    {
        // No model events: an imported club has no public text to translate.
        return Club::withoutEvents(fn (): Club => Club::query()->create([
            'country' => 'BE',
            ...$values,
            'slug' => Club::uniqueSlug($values['name']),
            'status' => ClubStatus::Draft,
            'is_partner' => false,
            'is_session_venue' => true,
            'show_on_corner_page' => false,
            'has_corner' => false,
            'corner_published' => false,
            'sort_order' => 0,
        ]));
    }

    private function fail(DataImportRow $row, ClubImportError $error): void
    {
        $row->update([
            'result' => DataImportRowResult::Failed,
            'errors' => [$this->error($error)],
        ]);
    }

    /**
     * @param  array<string, string|int>  $parameters
     * @return array{code: string, parameters: array<string, string|int>}
     */
    private function error(ClubImportError $error, array $parameters = []): array
    {
        return ['code' => $error->value, 'parameters' => $parameters];
    }
}
