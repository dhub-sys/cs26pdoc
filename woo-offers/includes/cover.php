<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Designs of the first page. Each is a drawing plus the places of its texts, used by both the PDF and the thumbnails. */
final class Cover
{
    const STYLES = ['slant' => 'Διαγώνιο', 'side' => 'Πλαϊνή στήλη', 'band' => 'Κεντρική ζώνη', 'minimal' => 'Μινιμαλιστικό', 'dark' => 'Σκούρο',
        'wave' => 'Κύμα', 'circles' => 'Κύκλοι', 'blocks' => 'Γεωμετρικό', 'frame' => 'Πλαίσιο'];
    const INK = '#101828';
    const MUTE = '#475467';
    const DARK = '#1b2432';

    /**
     * Drawing on a 210 x 297 page; {a} is the main colour, {o} the text on it, {t} its light tint.
     * Places are [x, y, width, height, align, colour]; the logo always stands on white. "cols" is how many details stand side by side.
     */
    public static function design(string $style): array
    {
        $i = self::INK; $m = self::MUTE; $d = self::DARK;
        $bar = static fn(float $x, float $y, string $c = '{a}'): string => '<rect x="' . $x . '" y="' . $y . '" width="16" height="1.4" fill="' . $c . '"/>';
        // Letterhead: logo left, business details right.
        $head = ['logo' => [16, 16, 68, 48, 'left', $i], 'company' => [88, 16, 106, 48, 'right', $m]];
        switch ($style) {
            case 'side':
                return ['art' => '<rect x="0" y="0" width="70" height="297" fill="{a}"/><rect x="70" y="0" width="2" height="297" fill="' . $d . '"/>' . $bar(86, 112),
                    'logo' => [86, 18, 108, 48, 'left', $i], 'title' => [86, 118.4, 108, 60, 'left', $i, $m], 'company' => [86, 250, 108, 32, 'left', $m],
                    'to' => [12, 118, 52, 74, 'left', '{o}'], 'facts' => [12, 200, 52, 84, 'left', '{o}'], 'cols' => 1];
            case 'band':
                return ['art' => '<rect x="0" y="104" width="210" height="54" fill="{a}"/><rect x="0" y="158" width="210" height="2" fill="' . $d . '"/>',
                    'logo' => [36, 34, 138, 50, 'center', $i], 'title' => [20, 118, 170, 36, 'center', '{o}', '{o}'], 'to' => [16, 178, 84, 60, 'left', $i],
                    'facts' => [116, 178, 78, 60, 'left', $i], 'cols' => 2, 'company' => [16, 258, 178, 26, 'center', $m]];
            case 'minimal':
                return $head + ['art' => $bar(16, 118) . '<rect x="16" y="214" width="178" height="0.35" fill="#b9c2cf"/>',
                    'title' => [16, 124.4, 160, 60, 'left', $i, $m], 'to' => [16, 222, 92, 62, 'left', $i], 'facts' => [120, 222, 74, 62, 'left', $i], 'cols' => 2];
            case 'dark':
                return $head + ['art' => '<rect x="0" y="82" width="210" height="215" fill="' . $d . '"/><rect x="0" y="80" width="210" height="2.4" fill="{a}"/><rect x="0" y="289" width="210" height="8" fill="{a}"/>' . $bar(16, 122),
                    'title' => [16, 128.4, 170, 56, 'left', '#ffffff', '#cbd5e1'], 'to' => [16, 214, 94, 66, 'left', '#ffffff'], 'facts' => [120, 214, 74, 66, 'left', '#ffffff'], 'cols' => 2];
            case 'wave':
                return $head + ['art' => '<path d="M0,176 C50,150 95,196 140,176 C172,162 192,160 210,166 L210,297 L0,297 Z" fill="{t}"/><path d="M0,192 C55,166 100,212 148,190 C176,177 196,178 210,184 L210,297 L0,297 Z" fill="{a}"/>' . $bar(16, 96),
                    'title' => [16, 102.4, 160, 46, 'left', $i, $m], 'to' => [16, 220, 94, 64, 'left', '{o}'], 'facts' => [120, 220, 74, 64, 'left', '{o}'], 'cols' => 2];
            case 'circles':
                return $head + ['art' => '<circle cx="196" cy="142" r="50" fill="{t}"/><circle cx="210" cy="176" r="36" fill="{a}"/><circle cx="156" cy="184" r="9" fill="' . $d . '"/><rect x="0" y="289" width="210" height="8" fill="{a}"/>' . $bar(16, 104),
                    'title' => [16, 110.4, 124, 62, 'left', $i, $m], 'to' => [16, 222, 92, 60, 'left', $i], 'facts' => [120, 222, 74, 60, 'left', $i], 'cols' => 2];
            case 'blocks':
                $u = '';
                // Tiles of 30 mm: [column, row, shape, colour].
                foreach ([[0, 0, 't', '{a}'], [1, 0, 'q', $d], [0, 1, 'q', '{t}'], [1, 1, 'b', '{a}'], [0, 2, 'b', $d], [1, 2, 'q', '{a}'], [0, 3, 'q', '{a}'], [1, 3, 't', '{t}'], [1, 4, 'b', $d]] as [$c, $r, $s, $f]) {
                    $x = 150 + 30 * $c; $y = 76 + 30 * $r;
                    $u .= $s === 'q' ? '<rect x="' . $x . '" y="' . $y . '" width="30" height="30" fill="' . $f . '"/>'
                        : '<polygon points="' . ($s === 't' ? "$x,$y " . ($x + 30) . ",$y " . ($x + 30) . ',' . ($y + 30) : "$x,$y " . ($x + 30) . ',' . ($y + 30) . " $x," . ($y + 30)) . '" fill="' . $f . '"/>';
                }
                return $head + ['art' => $u . $bar(16, 104), 'title' => [16, 110.4, 124, 62, 'left', $i, $m], 'to' => [16, 236, 92, 50, 'left', $i], 'facts' => [120, 236, 74, 50, 'left', $i], 'cols' => 2];
            case 'frame':
                return ['art' => '<rect x="9" y="9" width="192" height="279" fill="none" stroke="{a}" stroke-width="1.6"/><rect x="12" y="12" width="186" height="273" fill="none" stroke="{a}" stroke-width="0.3"/>' . $bar(97, 108) . '<rect x="30" y="250" width="150" height="0.3" fill="#b9c2cf"/>',
                    'logo' => [36, 34, 138, 50, 'center', $i], 'title' => [26, 114.4, 158, 44, 'center', $i, $m], 'to' => [36, 162, 138, 46, 'center', $i],
                    'facts' => [22, 220, 166, 24, 'center', $i], 'cols' => 4, 'company' => [22, 255, 166, 24, 'center', $m]];
        }
        return $head + ['art' => '<polygon points="0,181 210,143 210,147 0,185" fill="' . $d . '"/><polygon points="0,189 210,151 210,297 0,297" fill="{a}"/>' . $bar(16, 96),
            'title' => [16, 102.4, 150, 40, 'left', $i, $m], 'to' => [16, 208, 94, 74, 'left', '{o}'], 'facts' => [120, 208, 74, 74, 'left', '{o}'], 'cols' => 2];
    }

    public static function style(): string
    {
        $s = (string) Settings::get('cover_style');
        return isset(self::STYLES[$s]) ? $s : 'slant';
    }

    public static function svg(string $inner, string $attr = 'width="210mm" height="297mm"'): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" ' . $attr . ' viewBox="0 0 210 297">' . $inner . '</svg>';
    }

    /** Small picture of a design, with sample texts at their real places. Colours follow the page's --c-* variables. */
    public static function thumb(string $style): string
    {
        $d = self::design($style);
        $text = static function (array $b, array $lines, ?int $n = null): string {
            $out = '';
            $y = $b[1];
            foreach ($lines as [$size, $weight, $words, $colour]) {
                $y += $size * 1.35;
                $x = $b[4] === 'right' ? $b[0] + $b[2] : ($b[4] === 'center' ? $b[0] + $b[2] / 2 : $b[0]);
                $out .= '<text x="' . $x . '" y="' . round($y, 1) . '" font-size="' . $size . '" font-weight="' . $weight . '" text-anchor="' . ['left' => 'start', 'center' => 'middle', 'right' => 'end'][$b[4]] . '" fill="' . $colour . '">' . $words . '</text>';
            }
            return $out;
        };
        $t = $d['title'];
        $art = $d['art'] . $text($d['logo'], [[13, 700, 'LOGO', $d['logo'][5]]]) . $text($d['company'], [[4.6, 700, 'Επωνυμία', $d['company'][5]], [4, 400, 'Διεύθυνση · Τηλέφωνο', $d['company'][5]]])
            . $text($t, [[9.5, 700, $style === 'side' ? 'Προσφορά' : 'Οικονομική προσφορά', $t[5]], [5.6, 400, 'Τίτλος έργου', $t[6]]])
            . $text($d['to'], [[4, 400, 'Προς', $d['to'][5]], [7, 700, 'Πελάτης ΑΕ', $d['to'][5]], [4.2, 400, 'Στοιχεία πελάτη', $d['to'][5]]]);
        $f = $d['facts'];
        $w = $f[2] / $d['cols'];
        foreach (['Αριθμός', 'Κωδικός', 'Ημ/νία', 'Ισχύει έως'] as $n => $label) {
            $art .= $text([$f[0] + $w * ($n % $d['cols']), $f[1] + 17 * intdiv($n, $d['cols']), $w, 0, $f[4]], [[4, 400, $label, $f[5]], [5.4, 700, ['2026-001', 'PRJ-10', '01/09/26', '30/09/26'][$n], $f[5]]]);
        }
        return self::svg('<rect width="210" height="297" fill="#fff"/>' . strtr($art, ['{a}' => 'var(--c-a)', '{o}' => 'var(--c-o)', '{t}' => 'var(--c-t)']), 'aria-hidden="true"');
    }
}
