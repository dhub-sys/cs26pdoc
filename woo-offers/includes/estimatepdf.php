<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** The cost estimate of a request: description of the work, cost and ways to pay. */
final class EstimatePdf extends Pdf
{
    public static function report(array $e): string { return self::render($e + ['sum_brk' => 0, 'sum_gap' => 7, 'banks_brk' => 0, 'banks_gap' => 7]); }

    private function name(): string { return $this->o['doc_title'] ?: 'Εκτίμηση κόστους'; }

    public static function filename(array $e): string { return self::safe(($e['doc_title'] ?: 'Εκτίμηση κόστους') . ' ' . $e['number'] . ' - ' . $e['customer']['name']); }

    protected function label(): string { return $this->name() . ' ' . $this->o['number']; }

    protected function heading(): array { return [self::e($this->name()), $this->o['title']]; }

    protected function vars(): array
    {
        return ['{number}' => $this->o['number'], '{customer}' => $this->o['customer']['name'], '{company}' => $this->s['company'], '{title}' => $this->o['title'], '{date}' => Offer::dmy($this->o['estimate_date'])];
    }

    protected function facts(): array { return ['Αρ. αιτήματος' => $this->o['number'], 'Ημερομηνία' => Offer::dmy($this->o['estimate_date']), 'Ισχύει έως' => Offer::dmy($this->o['valid_until'])]; }

    protected function body(): string
    {
        $o = $this->o;
        $t = Estimates::totals($o);
        $about = ($o['intro'] !== '' ? '<p style="line-height:1.6">' . nl2br($this->plain($o['intro'])) . '</p>' : '') . ($o['package'] !== '' ? $this->facts_table(['Εκτός πακέτου' => $o['package']]) : '');
        $work = '<table class="items" repeat_header="1"><thead><tr><th>Εργασία</th><th class="r" style="width:30mm">Εκτιμώμενος<br>χρόνος</th><th class="r" style="width:29mm">Κόστος<br>προ ΦΠΑ</th></tr></thead><tbody>';
        $timed = false;
        foreach ($o['items'] as $i) {
            $timed = $timed || $i['price'] === null;
            $i['description'] = trim(($i['place'] === 'onsite' ? "Επιτόπου εργασία\n" : '') . $i['description']);
            $work .= '<tr><td><b style="color:#101828">' . self::e($i['title']) . '</b>' . ($i['description'] !== '' ? '<div style="font-size:8.4pt;line-height:1.55;color:#475467">' . nl2br(self::e($i['description'])) . '</div>' : '') . '</td><td class="r">' . ($i['billable'] ? Packages::hm($i['billable']) : '—') . '</td><td class="r"><b>' . Offer::money($i['cost']) . '</b></td></tr>';
        }
        if ($o['visits'] && $o['travel'] > 0) {
            $work .= '<tr><td><b style="color:#101828">Μετάβαση</b><div style="font-size:8.4pt;line-height:1.55;color:#475467">' . $o['visits'] . ($o['visits'] === 1 ? ' επίσκεψη' : ' επισκέψεις') . ' × ' . Offer::money($o['travel']) . '</div></td><td class="r">—</td><td class="r"><b>' . Offer::money($o['visits'] * $o['travel']) . '</b></td></tr>';
        }
        $work .= '</tbody></table>';
        if ($timed) {
            // Only the rules that were used.
            $used = array_unique(array_column(array_filter($o['items'], static fn($i) => $i['price'] === null), 'place'));
            $rules = array_map(static fn($p) => (Plans::differs($o) ? mb_strtolower(Plans::PLACES[$p]) . ', ' : '') . Plans::rates(Plans::at($o, $p)), Plans::differs($o) ? $used : ['remote']);
            $work .= '<p class="muted" style="margin-top:3mm;font-size:8.6pt">Τρόπος χρέωσης ανά εργασία: ' . self::e(implode(' · ', $rules)) . '. Οι τιμές είναι προ ΦΠΑ.</p>';
        }
        $sum = ($t['minutes'] ? ['Εκτιμώμενος χρόνος' => Packages::hm($t['minutes'])] : []) + ['Καθαρή αξία' => Offer::money($t['net']), 'ΦΠΑ ' . Offer::num($o['vat_rate']) . '%' => Offer::money($t['vat'])];
        return $this->section('Περιγραφή αιτήματος', $about) . $this->section('Εργασίες και κόστος', $work) . $this->totals($sum, $t['gross']) . $this->section('Τρόποι πληρωμής', $this->rich($o['payment']) . ($o['show_banks'] ? $this->banks() : ''))
            . $this->section('Σημειώσεις', $o['terms'] !== '' ? '<p style="line-height:1.6">' . nl2br($this->plain($o['terms'])) . '</p>' : '');
    }
}
