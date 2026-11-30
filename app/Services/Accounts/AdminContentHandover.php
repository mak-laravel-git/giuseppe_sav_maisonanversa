<?php

namespace App\Services\Accounts;

use App\Models\CommunitySession;
use App\Models\CommunitySessionScore;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Moves what admin accounts created to one super-admin (the heir), so deleting
 * those accounts does not take the content with them.
 */
class AdminContentHandover
{
    private const CHUNK = 500;

    /** Every "table.column" that names the admin who created or handled a row. */
    private const COLUMNS = [
        'clubs.submitted_by_id',
        'clubs.approved_by_id',
        'community_posts.author_id',
        'community_comments.author_id',
        'community_sessions.host_id',
        'community_session_messages.user_id',
        'community_session_messages.reported_by_id',
        'community_session_scores.submitted_by',
        'community_session_scores.reviewed_by',
        'community_reports.reporter_id',
        'app_notifications.created_by',
        'founding_circle_claims.reviewed_by_id',
        'monitoring_restarts.operator_id',
        'data_imports.user_id',
    ];

    /**
     * What would move to the heir. Reads only.
     *
     * @param  list<int>  $adminIds
     * @param  array<string, list<int>>  $deletedRows  table => ids that will be deleted, so they do not move.
     * @return array{
     *     handover: list<array{table: string, column: string, ids: list<int>}>,
     *     hostSeats: list<array{session_id: int, from: int, action: string}>,
     *     scoreTeams: list<array{score_id: int, team_a: list<int>, team_b: list<int>}>
     * }
     */
    public function plan(User $heir, array $adminIds, array $deletedRows = []): array
    {
        [$hostSeats, $scoreTeams] = $this->hostSeats($heir, $adminIds, $deletedRows['community_session_scores'] ?? []);

        return [
            'handover' => $this->rows($adminIds, $deletedRows),
            'hostSeats' => $hostSeats,
            'scoreTeams' => $scoreTeams,
        ];
    }

    /**
     * Apply a plan. Call inside a transaction, before the accounts are deleted.
     *
     * @param  list<array{table: string, column: string, ids: list<int>}>  $handover
     * @param  list<array{session_id: int, from: int, action: string}>  $hostSeats
     * @param  list<array{score_id: int, team_a: list<int>, team_b: list<int>}>  $scoreTeams
     */
    public function apply(int $heirId, array $handover, array $hostSeats, array $scoreTeams): void
    {
        foreach ($handover as $change) {
            foreach (array_chunk($change['ids'], self::CHUNK) as $ids) {
                DB::table($change['table'])->whereIn('id', $ids)->update([$change['column'] => $heirId]);
            }
        }

        foreach ($hostSeats as $seat) {
            $row = DB::table('community_session_participants')
                ->where('community_session_id', $seat['session_id'])
                ->where('user_id', $seat['from']);

            if ($seat['action'] === 'transfer') {
                $row->update(['user_id' => $heirId]);
            } else {
                $row->delete();
            }
        }

        foreach ($scoreTeams as $teams) {
            DB::table('community_session_scores')->where('id', $teams['score_id'])->update([
                'team_a' => json_encode($teams['team_a'], JSON_THROW_ON_ERROR),
                'team_b' => json_encode($teams['team_b'], JSON_THROW_ON_ERROR),
            ]);
        }
    }

    /**
     * Rows that move from an admin to the heir. Rows that go away with a deleted
     * parent are left out.
     *
     * @param  list<int>  $adminIds
     * @param  array<string, list<int>>  $deletedRows
     * @return list<array{table: string, column: string, ids: list<int>}>
     */
    private function rows(array $adminIds, array $deletedRows): array
    {
        $handover = [];

        foreach (self::COLUMNS as $target) {
            [$table, $column] = explode('.', $target);

            $ids = DB::table($table)
                ->whereIn($column, $adminIds)
                ->whereNotIn('id', $deletedRows[$table] ?? [])
                ->orderBy('id')
                ->pluck('id')
                ->map(fn (int|string $id): int => (int) $id)
                ->all();

            if ($ids !== []) {
                $handover[] = ['table' => $table, 'column' => $column, 'ids' => $ids];
            }
        }

        return $handover;
    }

    /**
     * The host also sits in the player list and in the score teams of their own
     * session, so those follow the session to the heir.
     *
     * @param  list<int>  $adminIds
     * @param  list<int>  $deletedScoreIds
     * @return array{0: list<array{session_id: int, from: int, action: string}>, 1: list<array{score_id: int, team_a: list<int>, team_b: list<int>}>}
     */
    private function hostSeats(User $heir, array $adminIds, array $deletedScoreIds): array
    {
        $seats = [];
        $teams = [];

        $sessions = CommunitySession::query()
            ->with(['participantRecords', 'scores'])
            ->whereIn('host_id', $adminIds)
            ->orderBy('id')
            ->get();

        foreach ($sessions as $session) {
            $hostId = (int) $session->host_id;

            if ($session->participantRecords->contains('user_id', $hostId)) {
                $seats[] = [
                    'session_id' => $session->id,
                    'from' => $hostId,
                    'action' => $session->participantRecords->contains('user_id', $heir->id) ? 'drop' : 'transfer',
                ];
            }

            foreach ($session->scores->sortBy('id') as $score) {
                $change = $this->teamsWithHeir($score, $hostId, $heir->id);

                if ($change !== null && ! in_array($score->id, $deletedScoreIds, true)) {
                    $teams[] = $change;
                }
            }
        }

        return [$seats, $teams];
    }

    /**
     * @return array{score_id: int, team_a: list<int>, team_b: list<int>}|null
     */
    private function teamsWithHeir(CommunitySessionScore $score, int $hostId, int $heirId): ?array
    {
        $teamA = array_map(intval(...), array_values((array) $score->team_a));
        $teamB = array_map(intval(...), array_values((array) $score->team_b));
        $players = [...$teamA, ...$teamB];

        if (! in_array($hostId, $players, true) || in_array($heirId, $players, true)) {
            return null;
        }

        $swap = fn (int $id): int => $id === $hostId ? $heirId : $id;

        return [
            'score_id' => $score->id,
            'team_a' => array_map($swap, $teamA),
            'team_b' => array_map($swap, $teamB),
        ];
    }
}
