<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** The part of the router for customers, renewals, the schedule and the statistics. */
final class Desk
{
    /** Pages that belong together: view of the menu entry => tabs. */
    const TABS = [
        'clients' => ['clients' => 'Πελάτες', 'mails' => 'Email'],
        'calendar' => ['calendar' => 'Ημερολόγιο', 'tasks' => 'Εργασίες'],
        'renewals' => ['renewals' => 'Ανανεώσεις', 'catalog' => 'Κατάλογος υπηρεσιών'],
        'offers' => ['offers' => 'Προσφορές', 'packages' => 'Πακέτα', 'contracts' => 'Συντήρηση', 'plans' => 'Πλάνα', 'estimates' => 'Αιτήματα'],
        'settings' => ['settings' => 'Ρυθμίσεις', 'log' => 'Ιστορικό', 'trash' => 'Κάδος'],
        'help' => ['help' => 'Documentation', 'changelog' => 'Changelog'],
    ];
    const PARENT = ['offer' => 'offers', 'package' => 'packages', 'contract' => 'contracts', 'plan' => 'plans', 'estimate' => 'estimates', 'client' => 'clients'];

    /** Menu entry and tab of a page. */
    public static function place(string $view): array
    {
        $tab = self::PARENT[$view] ?? $view;
        foreach (self::TABS as $menu => $tabs) {
            if (isset($tabs[$tab])) {
                return [$menu, $tab];
            }
        }
        return [$tab, ''];
    }

    /** What every page of the app needs to know: operators, lists of the task window, the signed-in person. */
    public static function client_data(): array
    {
        return ['me' => get_current_user_id(), 'team' => array_values(array_map(static fn($u) => array_diff_key($u, ['email' => 1]), Team::all())), 'states' => Tasks::CHOICE + ['all' => Tasks::STATUSES], 'mails' => (bool) Settings::get('task_mail'), 'today' => wp_date('Y-m-d')];
    }

    public static function post(string $action, array $in): void
    {
        $id = absint($in['id'] ?? 0);
        $q = Plans::text($in['q'] ?? '', 100);
        switch ($action) {
            case 'client_find':
                App::json(['items' => Clients::suggest($q)]);
            case 'lookup':
                App::json(['items' => mb_strlen($q) > 1 ? Clients::lookup($q) : []]);
            case 'client_docs':
                App::json(['items' => array_map(static fn($d) => ['v' => $d['view'] . ':' . $d['id'], 't' => $d['label'] . ' ' . $d['number'] . ($d['title'] !== '' ? ' · ' . $d['title'] : '')], $id ? Clients::docs($id, 60) : [])]);
            case 'client_save':
                App::json(['url' => App::url(['v' => 'client', 'id' => Clients::save($in)])]);
            case 'client_delete':
                Clients::delete($id);
                App::json(['url' => App::url(['v' => 'clients'])]);
            case 'trash_restore':
            case 'trash_purge':
                if (!App::can_configure()) {
                    App::json(['error' => 'Τον κάδο τον διαχειρίζονται οι διαχειριστές.'], 403);
                }
                $action === 'trash_restore' ? Trash::restore($id) : Trash::purge($id);
                break;
            case 'mail_get':
                App::json(Mails::show($id));
            case 'mail_again':
                Mails::again($id, Mailer::addresses($in['to'] ?? ''));
                break;
            case 'item_save':
                Services::save_item($in);
                break;
            case 'item_delete':
                Services::delete_item($id);
                break;
            case 'service_save':
                Services::save($in);
                break;
            case 'service_delete':
                Services::delete($id);
                break;
            case 'service_pay':
                Services::pay($in);
                break;
            case 'payment_undo':
                Services::undo($id);
                break;
            case 'service_message':
                [$subject, $body] = Services::message($list = self::together($in));
                App::json(['to' => $list[0]['email'], 'subject' => $subject, 'body' => $body, 'services' => array_map([Services::class, 'title'], $list)]);
            case 'service_remind':
                Services::remind(self::together($in), Mailer::addresses($in['to'] ?? ''), Plans::text($in['subject'] ?? '') ?: 'Ανανέωση υπηρεσιών', Plans::long($in['body'] ?? ''));
                break;
            case 'alerts':
                App::json(['now' => time(), 'items' => Tasks::alerts()]);
            case 'note_save':
                App::json(['ok' => true, 'id' => Notes::save($in)]);
            case 'note_get':
                App::json(['note' => array_intersect_key($n = Notes::find($id), ['id' => 1, 'status' => 1, 'cost' => 1, 'answers' => 1]) + ['name' => Notes::title($n)]]);
            case 'note_answer':
                Notes::answer($in);
                App::json(['ok' => true, 'said' => 'Αποθηκεύτηκε.']);
            case 'note_delete':
                Notes::delete($id);
                break;
            case 'task_get':
                $t = Tasks::find($id);
                App::json(['task' => $t, 'history' => Tasks::history($id), 'loggable' => Tasks::loggable($t['doc']), 'by' => Team::get($t['created_by'])['name']]);
            case 'task_save':
                App::json(['id' => Tasks::save($in)['id']]);
            case 'task_delete':
                Tasks::delete($id, ($in['scope'] ?? '') === 'next');
                break;
            case 'task_status':
                if (($in['status'] ?? '') === 'postponed') {
                    Tasks::postpone($id, Packages::date($in['day'] ?? ''), is_string($in['time'] ?? null) ? $in['time'] : '', Plans::long($in['note'] ?? ''));
                } else {
                    Tasks::status($id, is_string($in['status'] ?? null) ? $in['status'] : '');
                }
                break;
            case 'task_move':
                Tasks::move($id, (string) (is_string($in['day'] ?? null) ? $in['day'] : ''), (string) (is_string($in['time'] ?? null) ? $in['time'] : ''));
                break;
            case 'task_done':
                App::json(['ok' => true, 'said' => Tasks::finish($in)]);
            case 'task_comment':
                Tasks::comment($in);
                break;
            case 'comment_delete':
                Tasks::uncomment($id);
                break;
            default:
                return;
        }
        App::json(['ok' => true]);
    }

    /** Services of one message; they must be of the same customer. */
    private static function together(array $in): array
    {
        $list = array_map(static fn($i) => Services::find($i), array_slice(array_unique(array_map('absint', (array) ($in['ids'] ?? []))), 0, 50));
        if (!$list || count(array_unique(array_column($list, 'client_id'))) > 1) {
            throw new \RuntimeException('Διάλεξε υπηρεσίες του ίδιου πελάτη.');
        }
        return $list;
    }

    /** Data of a page; null when the view is not one of these. $go leaves for another page. */
    public static function page(string $v, callable $param, callable $go): ?array
    {
        switch ($v) {
            case 'clients':
                $f = ['q' => $param('q'), 'status' => $param('status'), 'page' => (int) $param('p')];
                return ['filter' => $f, 'list' => Clients::query($f)];
            case 'mails':
                $f = ['q' => $param('q'), 'kind' => $param('kind'), 'status' => $param('status'), 'page' => (int) $param('p')];
                return ['filter' => $f, 'list' => Mails::query($f)];
            case 'client':
                $id = (int) $param('id');
                $c = $id ? Clients::find($id) : Clients::blank();
                if (!$c) {
                    $go(['v' => 'clients']);
                }
                return ['client' => $c, 'list' => $id ? Mails::query(['client' => $id]) : [], 'docs' => $id ? Clients::docs($id) : [], 'services' => $id ? Services::query(['client' => $id]) : [], 'payments' => $id ? Services::payments($id) : [], 'catalog' => Services::catalog(),
                    'tasks' => $id ? Tasks::condense(Tasks::query(['client' => $id, 'open' => 1])) : [], 'done' => $id ? Archive::query(['client' => $id, 'status' => 'closed']) : []];
            case 'renewals':
                $w = $param('w');
                $w = isset(Services::WINDOWS[$w]) ? $w : '30';
                [$from, $to] = Services::window($w);
                $f = ['q' => $param('q'), 'w' => $w, 'from' => $from, 'to' => $to];
                $rows = Services::query(['q' => $f['q']] + ($w === 'all' ? [] : ['status' => 'active', 'from' => $from, 'to' => $to]));
                // Unpaid ones of earlier stay in sight and count, unless the period lies in the past.
                $all = $w !== 'all' && $to >= wp_date('Y-m-d');
                $late = !$all ? [] : Services::query(['q' => $f['q'], 'status' => 'active', 'from' => '1970-01-01', 'to' => Services::plus(-1)]);
                $has = array_column($rows, 'id');
                return ['filter' => $f, 'services' => array_merge(array_filter($late, static fn($s) => !in_array($s['id'], $has, true)), $rows), 'figures' => Services::figures($from, $to, $all), 'catalog' => Services::catalog()];
            case 'catalog':
                return ['catalog' => Services::catalog()];
            case 'calendar':
                return Planner::page($param);
            case 'tasks':
                if ($id = absint($param('task'))) {
                    $go(['v' => 'calendar', 'item' => $id]); // Links in older messages.
                }
                $f = ['who' => $param('who') ?: 'all', 'kind' => $param('kind'), 'q' => $param('q'), 'show' => ['done' => 'log', 'log' => 'log', 'board' => 'board'][$param('show')] ?? 'open'];
                $q = ['who' => $f['who'] === 'me' ? get_current_user_id() : ($f['who'] === 'none' ? 'none' : absint($f['who'])), 'kind' => isset(Tasks::KINDS[$f['kind']]) ? $f['kind'] : '', 'q' => $f['q']];
                if ($f['show'] === 'log') {
                    $f += ['status' => isset(Archive::SHOW[$param('status')]) ? $param('status') : '', 'after' => Packages::date($param('after')), 'before' => Packages::date($param('before'))];
                    $q['kind'] = $q['kind'] ?: ($f['kind'] === 'note' ? 'note' : '');
                    return ['filter' => $f, 'tasks' => [], 'log' => Archive::query($q + array_intersect_key($f, ['status' => 1, 'after' => 1, 'before' => 1]) + ['page' => (int) $param('p')])];
                }
                $q += ['open' => ['open' => 1], 'board' => ['since' => Services::plus(-14) . ' 00:00:00']][$f['show']];
                return ['filter' => $f, 'tasks' => Tasks::condense(Tasks::query($q)), 'notes' => $f['show'] === 'open' && $q['kind'] === '' ? Archive::query(['kind' => 'note', 'status' => 'open', 'who' => $q['who'], 'q' => $q['q']]) : null];
            case 'log':
            case 'trash':
                if (!App::can_configure()) {
                    $go();
                }
                if ($v === 'trash') {
                    return ['list' => Trash::query((int) $param('p'))];
                }
                $f = ['q' => $param('q'), 'action' => $param('action'), 'user' => absint($param('user')), 'page' => (int) $param('p')];
                return ['filter' => $f, 'list' => Log::query($f)];
            case 'stats':
                if (!App::can_configure()) {
                    $go();
                }
                $years = Stats::years();
                $year = (int) $param('year');
                $year = in_array($year, $years, true) ? $year : (int) wp_date('Y');
                return ['year' => $year, 'years' => $years, 'stats' => Stats::data($year)];
        }
        return null;
    }
}
