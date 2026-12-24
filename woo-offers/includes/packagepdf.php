<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** The report of a package: its terms, where it stands and the work done, in the same layout as the offers. */
final class PackagePdf extends Pdf
{
    public static function report(array $p): string
    {
        $p += ['entries' => Packages::entries($p['id']), 'payment' => '', 'sum_brk' => 0, 'sum_gap' => 7, 'banks_brk' => 0, 'banks_gap' => 7];
        return self::render($p);
    }

    public static function filename(array $p): string { return self::safe($p['customer']['name'] . ' - ' . $p['number']); }

    private function name(): string { return $this->o['title'] !== '' ? $this->o['title'] : $this->o['plan_name']; }

    protected function label(): string { return 'Πακέτο ' . $this->o['number'] . ' · ' . $this->name(); }

    protected function heading(): array { return [self::e($this->o['pdf_title']) ?: 'Αναλυτικό δελτίο εργασιών', $this->name()]; }

    protected function vars(): array
    {
        return ['{number}' => $this->o['number'], '{customer}' => $this->o['customer']['name'], '{company}' => $this->s['company'], '{title}' => $this->name(), '{date}' => wp_date('d/m/Y')];
    }

    protected function facts(): array
    {
        $o = $this->o;
        return ['Αρ. πακέτου' => $o['number'], 'Ημερομηνία έκδοσης' => wp_date('d/m/Y'), $o['mode'] === 'prepaid' ? 'Ημερομηνία αγοράς' : 'Ημερομηνία έναρξης' => Offer::dmy($o['start_date']),
            'Λήξη συνδρομής' => Offer::dmy(Packages::ends($o))];
    }

    private function description(): string
    {
        $o = $this->o;
        if ($o['description'] !== '') {
            return nl2br($this->plain($o['description']));
        }
        $steps = ', με ελάχιστη χρέωση ' . $o['min_minutes'] . '′ ανά αίτημα και στη συνέχεια διαβάθμιση ανά ' . $o['step_minutes'] . '′. Οι τιμές είναι προ ΦΠΑ.';
        $hour = Offer::money(Plans::hourly($o)) . ' / ώρα';
        return self::e([
            'prepaid' => 'Το προπληρωμένο πακέτο περιλαμβάνει ' . Offer::num($o['minutes'] / 60) . ' ώρες υποστήριξης, με κόστος ' . $hour . $steps,
            'ongoing' => $o['min_cost'] > 0 ? 'Κάθε αίτημα έχει ελάχιστη χρέωση ' . Offer::money($o['min_cost']) . ' για έως ' . $o['min_minutes'] . '′. Ο επιπλέον χρόνος χρεώνεται με ' . $hour . ', με διαβάθμιση ανά ' . $o['step_minutes'] . '′. Οι τιμές είναι προ ΦΠΑ.' : 'Το πλάνο χρεώνεται με ' . $hour . $steps,
            'subscription' => 'Συνδρομητικό πλάνο διάρκειας ' . $o['months'] . ($o['months'] === 1 ? ' μήνα' : ' μηνών') . ' με σταθερή αξία ' . Offer::money($o['cost']) . ' προ ΦΠΑ. Οι εργασίες καταγράφονται αναλυτικά, χωρίς ωριαία χρέωση.',
            'fixed' => 'Το πλάνο χρεώνεται με σταθερή τιμή ανά εργασία, όπως αναγράφεται σε κάθε εργασία του δελτίου. Οι τιμές είναι προ ΦΠΑ.',
        ][$o['mode']]);
    }

    /** The same icons as in the report of the Joomla component. */
    const ICONS = [
        'calendar' => '<rect x="4" y="5.5" width="16" height="14" rx="2"/><path d="M8 3.5v4M16 3.5v4M4 9.5h16"/>',
        'receipt' => '<path d="M6 3.5h12v17l-2-1.4-2 1.4-2-1.4-2 1.4-2-1.4-2 1.4v-17Z"/><path d="M9 8h6M9 12h6M9 16h4"/>',
        'euro' => '<path d="M18 7.2A6.5 6.5 0 0 0 7.2 9.5M6 11h9M6 14h8.5M7.2 15.5A6.5 6.5 0 0 0 18 17"/>',
        'clock' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.2v5.1l3.5 2.1"/>',
        'wallet' => '<path d="M5 6.5h12.5a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-11a2 2 0 0 1 2-2h10"/><path d="M14.5 11h5v5h-5a2.5 2.5 0 0 1 0-5Z"/><circle cx="15.3" cy="13.5" r=".55"/>',
        'hourglass' => '<path d="M7 4h10M7 20h10M8 4c0 3.4 1.2 5.3 4 8-2.8 2.7-4 4.6-4 8M16 4c0 3.4-1.2 5.3-4 8 2.8 2.7 4 4.6 4 8"/><path d="M9.7 17.3h4.6"/>',
    ];
    const FIGURE_ICONS = ['Διάρκεια συνδρομής' => 'calendar', 'Αξία προ ΦΠΑ' => 'receipt', 'Αξία με ΦΠΑ' => 'euro', 'Εργασίες' => 'receipt', 'Συνολικός χρόνος' => 'clock', 'Συνολικό κόστος προ ΦΠΑ' => 'wallet',
        'Υπόλοιπο χρόνου' => 'clock', 'Διαθέσιμο ποσό προ ΦΠΑ' => 'wallet', 'Χρησιμοποιήθηκαν' => 'hourglass', 'Υπέρβαση χρόνου' => 'clock', 'Αξία υπέρβασης προ ΦΠΑ' => 'wallet'];

    /** The two or three figures that matter for the kind of plan. */
    public static function figures(array $p, array $t): array
    {
        switch ($p['mode']) {
            case 'subscription':
                return ['Διάρκεια συνδρομής' => $p['months'] . ($p['months'] === 1 ? ' μήνας' : ' μήνες'), 'Αξία προ ΦΠΑ' => Offer::money($t['net']), 'Αξία με ΦΠΑ' => Offer::money($t['gross'])];
            case 'fixed':
                return ['Εργασίες' => (string) $t['count'], 'Συνολικό κόστος προ ΦΠΑ' => Offer::money($t['spent'])];
            case 'ongoing':
                return ['Συνολικός χρόνος' => Packages::hm($t['used']), 'Συνολικό κόστος προ ΦΠΑ' => Offer::money($t['spent'])];
        }
        return $t['left'] < 0
            ? ['Χρησιμοποιήθηκαν' => Packages::hm($t['used']), 'Υπέρβαση χρόνου' => Packages::hm(-$t['left']), 'Αξία υπέρβασης προ ΦΠΑ' => Offer::money(-$t['left_money'])]
            : ['Υπόλοιπο χρόνου' => Packages::hm($t['left']), 'Διαθέσιμο ποσό προ ΦΠΑ' => Offer::money(max(0, $t['left_money'])), 'Χρησιμοποιήθηκαν' => Packages::hm($t['used'])];
    }

    protected function body(): string
    {
        $o = $this->o;
        $t = Packages::summary($o, $o['entries']);
        $info = '<p style="line-height:1.6">' . $this->description() . '</p>' . $this->facts_table(['Πλάνο' => $o['plan_name'], 'Καλύπτει' => $o['covers'], 'Αιτήματα εκτός πακέτου' => preg_replace('/^ε/u', 'Ε', Plans::outside($o))]);
        $figures = self::figures($o, $t);
        $cells = [];
        foreach ($figures as $label => $value) {
            $bg = ';background-color:#f4f6fa;vertical-align:middle;padding:4mm ';
            $cells[] = '<td style="width:14mm' . $bg . '0 4mm 4mm;border-left:0.8mm solid ' . $this->s['accent'] . '">' . $this->icon(self::ICONS[self::FIGURE_ICONS[$label]], 9) . '</td>'
                . '<td style="width:' . round((178 - 4 * (count($figures) - 1)) / count($figures) - 14, 1) . 'mm' . $bg . '2mm 4mm 2mm"><span style="font-size:8pt;color:#475467">' . $label . '</span><br><span style="font-size:14pt;font-weight:bold;color:#101828">' . self::e($value) . '</span></td>';
        }
        $info .= '<table style="margin-top:6mm;page-break-inside:avoid"><tr>' . implode('<td style="width:4mm"></td>', $cells) . '</tr></table>';

        $free = $o['mode'] === 'subscription';
        $priced = $o['mode'] === 'fixed';
        $work = '<table class="items" repeat_header="1"><thead><tr><th style="width:23mm">Ημ/νία</th><th>Αίτημα / εργασία</th>' . ($priced ? '' : '<th class="r" style="width:20mm">Χρόνος</th>') . ($free ? '' : '<th class="r" style="width:27mm">' . ($priced ? 'Τιμή' : 'Κόστος') . '<br>προ ΦΠΑ</th>') . '</tr></thead><tbody>';
        foreach ($o['entries'] as $e) {
            $work .= '<tr><td style="white-space:nowrap">' . Offer::dmy($e['work_date']) . '</td><td><b style="color:#101828">' . self::e($e['title']) . '</b>' . ($e['description'] !== '' ? '<div style="font-size:8.4pt;line-height:1.55;color:#475467">' . nl2br(self::e($e['description'])) . '</div>' : '') . '</td>'
                . ($priced ? '' : '<td class="r">' . ($free && !$e['actual'] ? '—' : Packages::hm($free ? $e['actual'] : $e['billable'])) . '</td>') . ($free ? '' : '<td class="r"><b>' . Offer::money($e['cost']) . '</b></td>') . '</tr>';
        }
        if (!$o['entries']) {
            $work .= '<tr><td colspan="' . ($free || $priced ? 3 : 4) . '" class="muted">Δεν υπάρχουν καταχωρισμένες εργασίες.</td></tr>';
        }
        $work .= '</tbody></table>';

        $h = $this->section(self::e($o['section_title']) ?: 'Πληροφορίες πλάνου', $info) . $this->section(self::e($o['work_title']) ?: 'Εργασίες', $work);
        // Prepaid packages are already paid: no totals to pay and no bank accounts.
        if ($o['mode'] !== 'prepaid') {
            $rows = [$priced ? 'Πλήθος εργασιών' : 'Σύνολο χρόνου' => $priced ? (string) $t['count'] : Packages::hm($free ? $t['actual'] : $t['used'])];
            $h .= $this->totals($rows + ['Καθαρή αξία' => Offer::money($t['net']), 'ΦΠΑ ' . Offer::num($o['vat_rate']) . '%' => Offer::money($t['vat'])], $t['gross']) . $this->banks();
        }
        return $h;
    }
}
