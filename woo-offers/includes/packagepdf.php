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
        $site = $o['mode'] === 'prepaid' && [$o['on_min_minutes'], $o['on_step_minutes'], $o['travel_minutes']] !== [$o['min_minutes'], $o['step_minutes'], 0]
            ? ' Για επιτόπου εργασίες η ελάχιστη χρέωση είναι ' . $o['on_min_minutes'] . '′, με διαβάθμιση ανά ' . $o['on_step_minutes'] . '′' . ($o['travel_minutes'] ? ', και κάθε μετάβαση υπολογίζεται ως ' . $o['travel_minutes'] . '′' : '') . '.' : '';
        $steps = ', με ελάχιστη χρέωση ' . $o['min_minutes'] . '′ ανά αίτημα και στη συνέχεια διαβάθμιση ανά ' . $o['step_minutes'] . '′.' . $site . ' Οι τιμές είναι προ ΦΠΑ.';
        $hour = Offer::money(Plans::hourly($o)) . ' / ώρα';
        return self::e([
            'prepaid' => 'Το προπληρωμένο πακέτο περιλαμβάνει ' . Offer::num($o['minutes'] / 60) . ' ώρες υποστήριξης, με κόστος ' . $hour . $steps,
            'ongoing' => $o['min_cost'] > 0 ? 'Κάθε αίτημα έχει ελάχιστη χρέωση ' . Offer::money($o['min_cost']) . ' για έως ' . $o['min_minutes'] . '′. Ο επιπλέον χρόνος χρεώνεται με ' . $hour . ', με διαβάθμιση ανά ' . $o['step_minutes'] . '′. Οι τιμές είναι προ ΦΠΑ.' : 'Το πλάνο χρεώνεται με ' . $hour . $steps,
            'subscription' => 'Συνδρομητικό πλάνο διάρκειας ' . $o['months'] . ($o['months'] === 1 ? ' μήνα' : ' μηνών') . ' με σταθερή αξία ' . Offer::money($o['cost']) . ' προ ΦΠΑ. Οι εργασίες καταγράφονται αναλυτικά, χωρίς ωριαία χρέωση.',
            'fixed' => 'Το πλάνο χρεώνεται με σταθερή τιμή ανά εργασία, όπως αναγράφεται σε κάθε εργασία του δελτίου. Οι τιμές είναι προ ΦΠΑ.',
        ][$o['mode']]);
    }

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

    /** Rows with the rules that the description does not say. */
    private function rules(): array
    {
        $o = $this->o;
        $rows = $o['mode'] === 'ongoing' && $o['description'] === '' && Plans::differs($o) ? array_slice(Plans::rules($o), 1, null, true) : Plans::outside($o);
        $out = [];
        foreach ($rows as $k => $v) {
            $out[$o['mode'] === 'ongoing' ? $k : ($k === 'Χρέωση' ? 'Αιτήματα εκτός πακέτου' : 'Εκτός πακέτου: ' . mb_strtolower($k))] = mb_strtoupper(mb_substr($v, 0, 1)) . mb_substr($v, 1);
        }
        return $out;
    }

    /** What the work list says about an on-site visit. */
    private function visit(array $e): string
    {
        if ($e['place'] !== 'onsite') {
            return '';
        }
        $o = $this->o;
        return '<div style="font-size:8.4pt;color:#667085">Επιτόπου' . ($e['travel'] ? ', με μετάβαση ' . ($o['mode'] === 'prepaid' ? $o['travel_minutes'] . '′' : Offer::money($o['travel'])) : '') . '</div>';
    }

    protected function body(): string
    {
        $o = $this->o;
        $t = Packages::summary($o, $o['entries']);
        $info = '<p style="line-height:1.6">' . $this->description() . '</p>' . $this->facts_table(['Πλάνο' => $o['plan_name'], 'Καλύπτει' => $o['covers']] + $this->rules());
        $figures = self::figures($o, $t);
        $boxes = [];
        foreach ($figures as $label => $value) {
            $boxes[$label] = [self::FIGURE_ICONS[$label], $value];
        }
        $info .= $this->boxes($boxes);

        $free = $o['mode'] === 'subscription';
        $priced = $o['mode'] === 'fixed';
        $work = '<table class="items" repeat_header="1"><thead><tr><th style="width:23mm">Ημ/νία</th><th>Αίτημα / εργασία</th>' . ($priced ? '' : '<th class="r" style="width:20mm">Χρόνος</th>') . ($free ? '' : '<th class="r" style="width:27mm">' . ($priced ? 'Τιμή' : 'Κόστος') . '<br>προ ΦΠΑ</th>') . '</tr></thead><tbody>';
        foreach ($o['entries'] as $e) {
            $work .= '<tr><td style="white-space:nowrap">' . Offer::dmy($e['work_date']) . '</td><td><b style="color:#101828">' . self::e($e['title']) . '</b>' . $this->visit($e) . ($e['description'] !== '' ? '<div style="font-size:8.4pt;line-height:1.55;color:#475467">' . nl2br(self::e($e['description'])) . '</div>' : '') . '</td>'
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
