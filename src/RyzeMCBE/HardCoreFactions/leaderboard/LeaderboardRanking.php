<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\leaderboard;

/** Numeric rankings over the core's existing UUID-owned records. */
final class LeaderboardRanking{
    public const TYPES = ['kills', 'kdr', 'ftop', 'balance'];

    public static function build(array $stats, array $users, array $factions) : array{
        $rows = array_fill_keys(self::TYPES, []);
        foreach($stats as $uuid => $record){
            $kills = (int) ($record['kills'] ?? 0);
            $deaths = (int) ($record['deaths'] ?? 0);
            $player = ['id' => (string) $uuid, 'name' => (string) ($users[$uuid]['name'] ?? $uuid), 'skinUuid' => (string) $uuid];
            $rows['kills'][] = $player + ['value' => $kills];
            // Keep the original zero-death rule; format only after sorting.
            $rows['kdr'][] = $player + ['value' => $deaths === 0 ? 0.0 : $kills / $deaths];
        }
        foreach($users as $uuid => $record){
            $rows['balance'][] = ['id' => (string) $uuid, 'name' => (string) ($record['name'] ?? $uuid),
                'skinUuid' => (string) $uuid, 'value' => (int) ($record['balance'] ?? 0)];
        }
        foreach($factions as $id => $record){
            $rows['ftop'][] = ['id' => (string) $id, 'name' => (string) $record['name'],
                'skinUuid' => (string) $record['leader'], 'value' => (int) ($record['points'] ?? 0)];
        }
        foreach($rows as &$ranking){
            usort($ranking, static fn(array $a, array $b) : int => ($b['value'] <=> $a['value'])
                ?: strcasecmp($a['name'], $b['name']) ?: strcmp($a['id'], $b['id']));
            $ranking = array_slice($ranking, 0, 10);
        }
        unset($ranking);
        return $rows;
    }

    public static function format(string $type, int|float $value) : string{
        if($type === 'kdr'){return number_format($value, 2);}
        // Balances may reach PHP_INT_MAX; converting to float changes digits.
        return ($type === 'balance' ? '$' : '') . preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', (string) $value);
    }
}
