<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** The pages of the calendar: a day with its hours, the notes of a day, a month, one item, a search. */
final class Planner
{
    /** Hours of the day page; anything earlier or later stands in the first or the last one. */
    const HOURS = [7, 22];
    const MONTHS_OF = [1 => 'Ιανουαρίου', 'Φεβρουαρίου', 'Μαρτίου', 'Απριλίου', 'Μαΐου', 'Ιουνίου', 'Ιουλίου', 'Αυγούστου', 'Σεπτεμβρίου', 'Οκτωβρίου', 'Νοεμβρίου', 'Δεκεμβρίου'];
    const ICONS = [
        'person' => '<circle cx="12" cy="8" r="3.6"/><path d="M5 20c.5-4 3.3-6 7-6s6.500 2 7 6"/>', 'pin' => '<path d="M12 21s7-6.200 7-11.500A7 7 0 0 0 5 9.500C5 14.800 12 21 12 21z"/><circle cx="12" cy="9.500" r="2.500"/>',
        'talk' => '<path d="M4 5h16v11H10l-4.500 4V16H4z"/>', 'bell' => '<path d="M6 9a6 6 0 1 1 12 0c0 6 2.500 7 2.500 7h-17S6 15 6 9M10 19.500a2.200 2.200 0 0 0 4 0"/>', 'phone' => '<path d="M5 4h4l1.700 4.500L8.500 10a12 12 0 0 0 5.500 5.500l1.500-2.200L20 15v4c0 .600-.400 1-1 1A15 15 0 0 1 4 5c0-.600.400-1 1-1z"/>',
        'mail' => '<rect x="3.500" y="5.500" width="17" height="13" rx="2"/><path d="M4 7l8 6 8-6"/>', 'firm' => '<path d="M4 20V6l8-3 8 3v14M9 20v-4h6v4M9 9h.01M15 9h.01M9 12.500h.01M15 12.500h.01"/>', 'doc' => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4"/>',
        'again' => '<path d="M20 11a8 8 0 0 0-14.500-4M4 4v4h4M4 13a8 8 0 0 0 14.500 4M20 20v-4h-4"/>', 'star' => '<path d="M12 4l2.400 5 5.600.800-4 3.900.900 5.500-4.900-2.600-4.900 2.600.900-5.500-4-3.900 5.600-.800z"/>', 'lock' => '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
    ];

    public static function icon(string $k): string { return '<svg viewBox="0 0 24 24" aria-hidden="true">' . self::ICONS[$k] . '</svg>'; }

    public static function long_date(string $d): string { return Tasks::weekday($d) . ' ' . (int) substr($d, 8) . ' ' . self::MONTHS_OF[(int) substr($d, 5, 2)] . ' ' . substr($d, 0, 4); }

    /** "10:00–11:30", "Χωρίς ώρα", or that it stands on its deadline. */
    public static function hours(array $t): string
    {
        if ($t['day'] === '') {
            return $t['due'] === '' ? 'Χωρίς ημερομηνία' : 'Προθεσμία';
        }
        if ($t['time'] === '') {
            return 'Χωρίς ώρα';
        }
        $end = (int) substr($t['time'], 0, 2) * 60 + (int) substr($t['time'], 3) + $t['minutes'];
        return $t['time'] . ($t['minutes'] ? '–' . sprintf('%02d:%02d', intdiv($end, 60) % 24, $end % 60) : '');
    }

    public static function plus(string $day, int $n): string { return gmdate('Y-m-d', strtotime($day . ' UTC') + $n * DAY_IN_SECONDS); }

    /** Monday of the week of a day. */
    private static function monday(string $day): string { return self::plus($day, -(((int) gmdate('w', strtotime($day . ' UTC')) + 6) % 7)); }

    private static function by_day(array $tasks): array
    {
        $out = [];
        foreach ($tasks as $t) {
            $out[$t['day'] ?: $t['due']][] = $t;
        }
        return $out;
    }

    public static function page(callable $param): array
    {
        $day = Packages::date($param('d')) ?: wp_date('Y-m-d');
        $who = $param('who');
        $who = $who === 'none' ? 'none' : (isset(Team::all()[absint($who)]) ? absint($who) : 0);
        $o = ['day' => $day, 'who' => $who, 'q' => $param('q'), 'today' => wp_date('Y-m-d')];
        if ($id = absint($param('item'))) {
            $t = Tasks::query(['id' => $id])[0] ?? null;
            return ['plan' => $o + ['mode' => 'item', 'task' => $t, 'history' => $t ? Tasks::history($id) : []]];
        }
        if ($o['q'] !== '') {
            return ['plan' => $o + ['mode' => 'search', 'tasks' => Tasks::query(['q' => $o['q'], 'log' => 1, 'limit' => 60]), 'found' => Notes::search($o['q'])]];
        }
        $expiring = static function (string $from, string $to): array {
            $out = [];
            foreach (Services::query(['status' => 'active', 'from' => $from, 'to' => $to]) as $s) {
                $out[$s['expiry_date']][] = $s;
            }
            return $out;
        };
        if ($param('p') === 'month') {
            $first = substr($day, 0, 8) . '01';
            $from = self::monday($first);
            $to = self::plus(self::monday(gmdate('Y-m-t', strtotime($first . ' UTC'))), 6);
            return ['plan' => $o + ['mode' => 'month', 'from' => $from, 'to' => $to, 'by' => self::by_day(Tasks::query(['from' => $from, 'to' => $to, 'who' => $who, 'limit' => 3000])), 'counts' => Notes::counts($from, $to), 'expiring' => $expiring($from, $to)]];
        }
        $from = self::monday($day);
        $by = self::by_day(Tasks::query(['from' => $from, 'to' => self::plus($from, 6), 'who' => $who]));
        $o += ['week' => array_map(static fn($i) => self::plus($from, $i), range(0, 6)), 'by' => $by, 'items' => $by[$day] ?? [], 'counts' => Notes::counts($from, self::plus($from, 6)), 'notes' => Notes::on($day), 'followups' => Notes::followups($day)];
        if ($param('p') === 'notes') {
            return ['plan' => $o + ['mode' => 'notes', 'mine' => Notes::mine()]];
        }
        $after = max($day, $o['today']);
        $mine = static fn(string $a, string $b): array => Tasks::query(['open' => 1, 'who' => get_current_user_id(), 'from' => $a, 'to' => $b, 'limit' => 200]);
        return ['plan' => $o + ['mode' => 'day', 'answers' => Archive::answers('task_id', array_column($by[$day] ?? [], 'id')), 'late' => $mine('1970-01-01', Services::plus(-1)), 'next' => Tasks::condense($mine(self::plus($after, 1), self::plus($after, 7))), 'expiring' => $expiring($day, $day)[$day] ?? []]];
    }

    /** Marks the words of a search in a text; without regard to accents. */
    public static function mark(string $text, string $q): string
    {
        $like = ['α' => 'αά', 'ε' => 'εέ', 'η' => 'ηή', 'ι' => 'ιίϊΐ', 'ο' => 'οό', 'υ' => 'υύϋΰ', 'ω' => 'ωώ', 'σ' => 'σς'];
        $words = array_filter(preg_split('/\s+/u', trim($q)) ?: [], static fn($w) => mb_strlen($w) > 1);
        $parts = array_map(static fn($w) => implode('', array_map(static function ($c) use ($like) {
            foreach ($like as $set) {
                if (mb_strpos($set, mb_strtolower($c)) !== false) {
                    return '[' . $set . ']';
                }
            }
            return preg_quote($c, '/');
        }, mb_str_split($w))), $words);
        if (!$parts) {
            return esc_html($text);
        }
        $out = '';
        foreach (preg_split('/(' . implode('|', $parts) . ')/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text] as $i => $s) {
            $out .= $i % 2 ? '<mark>' . esc_html($s) . '</mark>' : esc_html($s);
        }
        return $out;
    }

    /** A piece of a text around the first word that was searched. */
    public static function snippet(string $text, string $q): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        $at = mb_stripos($text, explode(' ', trim($q))[0]);
        $from = $at === false ? 0 : max(0, $at - 50);
        return ($from ? '…' : '') . mb_substr($text, $from, 160) . (mb_strlen($text) > $from + 160 ? '…' : '');
    }
}
