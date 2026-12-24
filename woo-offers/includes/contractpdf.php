<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** The monthly maintenance report: what was done, by kind of work, and what comes next. Carries no prices. */
final class ContractPdf extends Pdf
{
    public static function report(array $c, string $month): string
    {
        return self::render(['month' => $month, 'report' => Contracts::report($c['id'], $month), 'sum' => Contracts::summary(Contracts::works($c['id'], $month)), 'payment' => ''] + $c);
    }

    public static function file(array $c, string $month): string { return self::safe('Συντήρηση ' . Contracts::month_name($month) . ' - ' . $c['customer']['name']); }

    protected function label(): string { return 'Αναφορά συντήρησης · ' . Contracts::month_name($this->o['month']); }

    protected function heading(): array { return ['Αναφορά συντήρησης', Contracts::month_name($this->o['month']) . ($this->o['title'] !== '' ? ' · ' . $this->o['title'] : '')]; }

    protected function vars(): array
    {
        return ['{number}' => $this->o['number'], '{customer}' => $this->o['customer']['name'], '{company}' => $this->s['company'], '{title}' => $this->o['title'], '{date}' => wp_date('d/m/Y')];
    }

    protected function facts(): array { return ['Αρ. συμβολαίου' => $this->o['number'], 'Περίοδος' => Contracts::month_name($this->o['month']), 'Ημερομηνία έκδοσης' => wp_date('d/m/Y')]; }

    private function text(string $t): string { return $t === '' ? '' : '<p style="line-height:1.6">' . nl2br($this->plain($t)) . '</p>'; }

    protected function body(): string
    {
        $o = $this->o;
        $t = $o['sum'];
        $intro = $o['report']['summary'] !== '' ? $o['report']['summary']
            : ($t['count'] ? 'Ακολουθούν οι εργασίες συντήρησης που έγιναν ' . Contracts::in_month($o['month']) . '.' : 'Δεν καταγράφηκαν εργασίες ' . Contracts::in_month($o['month']) . '.');
        $figures = ['Εργασίες' => ['check', (string) $t['count']]];
        if ($o['show_time'] && $t['minutes']) {
            $figures['Χρόνος εργασίας'] = ['clock', Packages::hm($t['minutes'])];
        }
        $figures['Επισκέψεις στον χώρο σας'] = ['pin', (string) $t['visits']];
        if ($t['action']) {
            $figures['Χρειάζονται ενέργεια'] = ['alert', (string) $t['action']];
        }
        $covers = $o['covers'] !== '' ? '<p style="margin-top:5mm;line-height:1.6"><b style="color:#101828">Καλύπτονται:</b> ' . nl2br($this->plain($o['covers'])) . '</p>' : '';
        return $this->section('Σύνοψη μήνα', $this->text($intro) . $this->boxes($figures) . $covers) . $this->section('Εργασίες που έγιναν', $this->works($t['works']))
            . $this->section('Προτάσεις και επόμενα βήματα', $this->text($o['report']['next']));
    }

    /** A table for every kind of work, in the order of the categories. */
    private function works(array $works): string
    {
        $h = '';
        $time = $this->o['show_time'];
        $tint = self::tint($this->s['accent'], .14);
        $th = 'background-color:' . $tint . ';color:#101828;vertical-align:middle;padding:2.4mm ';
        foreach (Contracts::CATEGORIES as $key => [$label, $icon]) {
            $rows = array_filter($works, static fn($w) => $w['category'] === $key);
            if (!$rows) {
                continue;
            }
            $h .= ($h !== '' ? '<div style="height:3.5mm;font-size:1pt">&nbsp;</div>' : '') . '<table class="items" repeat_header="1"><thead><tr><th style="width:11mm;' . $th . '1mm 2.4mm 3mm">' . $this->icon(self::ICONS[$icon], 6) . '</th><th colspan="' . ($time ? 3 : 2) . '" style="font-size:10pt;' . $th . '2mm">' . self::e($label) . '</th></tr></thead><tbody>';
            foreach ($rows as $w) {
                $bad = $w['status'] === 'action';
                $h .= '<tr><td style="width:11mm;padding:3.2mm 1mm 3.2mm 3.6mm">' . $this->icon(self::ICONS[$bad ? 'alert' : 'check'], 4.6, $bad ? '#b54708' : '#12805c') . '</td>'
                    . '<td style="padding:3mm 2mm"><b style="color:#101828">' . self::e($w['title']) . '</b>' . ($bad ? '<span style="color:#b54708;font-size:8.2pt"> · Χρειάζεται ενέργεια</span>' : '')
                    . ($w['description'] !== '' ? '<div style="font-size:8.4pt;line-height:1.55;color:#475467">' . nl2br(self::e($w['description'])) . '</div>' : '') . '</td>'
                    . ($time ? '<td class="r" style="width:16mm;padding:3mm 2mm">' . ($w['minutes'] ? Packages::hm($w['minutes']) : '') . '</td>' : '')
                    . '<td class="r" style="width:28mm;padding:3mm 2mm;color:#475467">' . Offer::dmy($w['work_date']) . ($w['place'] === 'onsite' ? '<br><span style="font-size:8pt">Επιτόπου</span>' : '') . '</td></tr>';
            }
            $h .= '</tbody></table>';
        }
        return $h;
    }
}
