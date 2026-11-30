<?php

namespace App\Services\Import\Clubs;

use App\Models\Club;
use Illuminate\Support\Str;

/**
 * Finds the club a row is about. Two clubs are the same when name and city
 * match, ignoring capitals, accents, punctuation and the known spellings of a city.
 */
class ClubMatcher
{
    /** @var array<int, Club> */
    private array $byId = [];

    /** @var array<int, string> */
    private array $keys = [];

    /** @var array<string, array<int, Club>> */
    private array $byKey = [];

    /** @var array<string, string> Spelling => canonical city. */
    private array $cities = [];

    /**
     * @param  array<string, list<string>>  $cityAliases  Canonical city => other spellings.
     * @param  iterable<Club>  $clubs
     */
    public function __construct(array $cityAliases, iterable $clubs = [])
    {
        foreach ($cityAliases as $city => $spellings) {
            foreach ($spellings as $spelling) {
                $this->cities[$this->normalise($spelling)] = $this->normalise($city);
            }
        }

        foreach ($clubs as $club) {
            $this->add($club);
        }
    }

    /**
     * Index a new club, or index an existing one again after it was renamed.
     */
    public function add(Club $club): void
    {
        $id = (int) $club->getKey();

        if (isset($this->keys[$id])) {
            unset($this->byKey[$this->keys[$id]][$id]);
        }

        $key = $this->key((string) $club->name, (string) $club->city);

        $this->byId[$id] = $club;
        $this->keys[$id] = $key;
        $this->byKey[$key][$id] = $club;
    }

    public function find(int $id): ?Club
    {
        return $this->byId[$id] ?? null;
    }

    /**
     * @return list<Club>
     */
    public function matching(string $name, string $city): array
    {
        return array_values($this->byKey[$this->key($name, $city)] ?? []);
    }

    public function key(string $name, string $city): string
    {
        return $this->normalise($name).'|'.$this->city($city);
    }

    /**
     * Guards an id that came from another database: at least the name or the
     * city of the row has to agree with the club.
     */
    public function identifies(Club $club, string $name, string $city): bool
    {
        return ($name !== '' && $this->normalise($name) === $this->normalise((string) $club->name))
            || ($city !== '' && $this->city($city) === $this->city((string) $club->city));
    }

    private function city(string $city): string
    {
        $normalised = $this->normalise($city);

        return $this->cities[$normalised] ?? $normalised;
    }

    private function normalise(string $value): string
    {
        $letters = (string) preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii($value)));

        // Scripts without a Latin spelling keep their own characters.
        return $letters !== '' ? $letters : Str::lower(Str::squish($value));
    }
}
