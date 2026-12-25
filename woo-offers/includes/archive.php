<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** What was done and what is pending: tasks, appointments and notes with a status, with their answers and cost. */
final class Archive
{
    const SHOW = ['' => 'Όλα', 'open' => 'Εκκρεμή', 'waiting' => 'Σε αναμονή', 'done' => 'Ολοκληρωμένα', 'cancelled' => 'Ακυρωμένα'];
    const PER_PAGE = 50;

    public static function title(string $body): string { return mb_strimwidth(explode("\n", trim($body))[0], 0, 160, '…'); }

    /** Written answers per item. $of: task_id or note_id. */
    public static function answers(string $of, array $ids): array
    {
        global $wpdb;
        $ids = array_filter(array_map('intval', $ids));
        $out = [];
        foreach ($ids ? $wpdb->get_results("SELECT $of item, user_id, body, created_at FROM " . Install::comments() . " WHERE kind='comment' AND $of IN (" . implode(',', $ids) . ') ORDER BY id', ARRAY_A) : [] as $r) {
            $out[$r['item']][] = ['who' => Team::get((int) $r['user_id'])['name'], 'at' => wp_date('d/m/Y H:i', get_gmt_from_date($r['created_at'], 'U')), 'body' => $r['body']];
        }
        return $out;
    }

    /** Filters: q, who (id, 'none'), kind (task, appointment, note), client, after, before, status, page. */
    public static function query(array $f): array
    {
        $all = [];
        $f += ['kind' => '', 'status' => '', 'page' => 1];
        if ($f['kind'] !== 'note') {
            // Oldest first, so that of a repetition the next one stays.
            foreach (Tasks::condense(array_reverse(Tasks::query(['log' => 1, 'limit' => 5000] + array_diff_key($f, ['status' => 1])))) as $t) {
                $all[] = ['type' => 'task', 'id' => $t['id'], 'at' => substr((string) $t['done_at'], 0, 10) ?: ($t['day'] ?: ($t['due'] ?: substr($t['created_at'], 0, 10))), 'time' => $t['done_at'] ? '' : $t['time'], 'title' => $t['title'], 'text' => $t['description'], 'status' => $t['status'], 'cost' => $t['cost'], 'users' => $t['users'], 'late' => $t['late'],
                    'info' => [Tasks::KINDS[$t['kind']], $t['client'], $t['doc_label'], $t['location'], $t['spent'] ? Packages::hm($t['spent']) . ' ώρες' : '']];
            }
        }
        // Notes have neither a customer nor an assignment.
        if (in_array($f['kind'], ['', 'note'], true) && empty($f['client']) && ($f['who'] ?? '') !== 'none') {
            foreach (Notes::log($f + ['limit' => 5000]) as $n) {
                $all[] = ['type' => 'note', 'id' => (int) $n['id'], 'at' => $n['at'], 'time' => '', 'title' => self::title($n['body']), 'text' => trim(explode("\n", $n['body'], 2)[1] ?? ''), 'status' => $n['status'], 'cost' => $n['cost'] === null ? null : (float) $n['cost'], 'users' => [(int) $n['user_id']], 'late' => false,
                    'info' => ['Σημείωση ' . Offer::dmy($n['day'])], 'url' => App::url(['v' => 'calendar', 'd' => $n['day'], 'p' => 'notes'])];
            }
        }
        usort($all, static fn($a, $b) => [$b['at'], $b['time'], $b['id']] <=> [$a['at'], $a['time'], $a['id']]);
        $counts = array_fill_keys(array_keys(self::SHOW), 0);
        $in = static fn(array $x, string $s): bool => $s === '' || $x['status'] === $s || ($s === 'open' && Tasks::is_open($x)) || ($s === 'closed' && !Tasks::is_open($x));
        foreach ($all as $x) {
            foreach ($counts as $s => $n) {
                $counts[$s] += (int) $in($x, (string) $s);
            }
        }
        $rows = array_values(array_filter($all, static fn($x) => $in($x, $f['status'])));
        $pages = max(1, (int) ceil(count($rows) / self::PER_PAGE));
        $page = min($pages, max(1, (int) $f['page']));
        $cost = array_sum(array_column($rows, 'cost'));
        $rows = array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE);
        foreach (['task', 'note'] as $type) {
            $answers = self::answers($type . '_id', array_column(array_filter($rows, static fn($x) => $x['type'] === $type), 'id'));
            foreach ($rows as &$x) {
                if ($x['type'] === $type) {
                    $x['answers'] = $answers[$x['id']] ?? [];
                }
            }
            unset($x);
        }
        return ['rows' => $rows, 'counts' => $counts, 'cost' => $cost, 'page' => $page, 'pages' => $pages];
    }
}
