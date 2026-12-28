<?php
namespace WooOffers;

defined('ABSPATH') || exit;

use WooOffersLib\Mpdf\Mpdf;

/** Builds the A4 document of an offer. */
class Pdf
{
    protected Mpdf $pdf;
    protected array $o;
    protected array $s;
    private int $images = 0;
    private int $sections = 0;

    /** Private working folder of mPDF (font metrics, temporary images; never finished offers). */
    private static function tmp(): string
    {
        // Not every server reads .htaccess, so the name cannot be guessed either.
        $dir = wp_get_upload_dir()['basedir'] . '/woo-offers-cache-' . substr(wp_hash('woo-offers-cache'), 0, 20);
        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
            file_put_contents($dir . '/.htaccess', "Require all denied\n");
            file_put_contents($dir . '/index.html', '');
        }
        return $dir;
    }

    /** The folder that versions before 2.4 used. */
    public static function forget_old_cache(): void
    {
        $dir = wp_get_upload_dir()['basedir'] . '/woo-offers-cache';
        if (!is_dir($dir) || is_link($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }

    public static function filename(array $o): string
    {
        return self::safe('Προσφορά ' . $o['number'] . ' - ' . $o['customer']['name']);
    }

    protected static function safe(string $name): string { return trim(preg_replace('#[\\\\/:*?"<>|\x00-\x1f]+#u', '-', $name), ' -.') . '.pdf'; }

    public static function render(array $o): string { return (new static($o))->build(); }

    final private function __construct(array $o)
    {
        require_once WOO_OFFERS_DIR . 'lib/autoload.php';
        wp_raise_memory_limit('admin');
        $this->o = $o;
        $this->s = Settings::all();
        $this->pdf = new Mpdf([
            'mode' => 'utf-8', 'format' => 'A4', 'tempDir' => self::tmp(),
            'fontDir' => [WOO_OFFERS_DIR . 'lib/fonts'],
            'fontdata' => ['geom' => ['R' => 'Geom-Regular.ttf', 'B' => 'Geom-Bold.ttf'], 'dejavusans' => ['R' => 'DejaVuSans.ttf', 'B' => 'DejaVuSans-Bold.ttf']],
            'default_font' => 'geom', 'default_font_size' => 9.5, 'backupSubsFont' => ['dejavusans'], 'useSubstitutions' => true, 'backupSIPFont' => '',
            'margin_left' => 16, 'margin_right' => 16, 'margin_top' => 28, 'margin_bottom' => 24, 'margin_header' => 9, 'margin_footer' => 9,
        ]);
        $this->pdf->shrink_tables_to_fit = 1;
        $this->pdf->SetTitle($this->label());
        $this->pdf->SetAuthor((string) $this->s['company']);
        $this->pdf->SetCreator('Co.In');
    }

    /** What the running header calls the document. */
    protected function label(): string { return 'Προσφορά ' . $this->o['number'] . ($this->o['title'] !== '' ? ' · ' . $this->o['title'] : ''); }

    /** Title (safe HTML) and subtitle (text). */
    protected function heading(): array { return [$this->plain($this->o['doc_title']) ?: 'Προσφορά', $this->o['title']]; }

    protected function facts(): array
    {
        $o = $this->o;
        return ['Αρ. προσφοράς' => $o['number'], 'Κωδικός προσφοράς' => $o['code'], 'Ημερομηνία' => Offer::dmy($o['offer_date']), 'Ισχύει έως' => Offer::dmy($o['valid_until'])];
    }

    protected function vars(): array { return Offer::vars($this->o); }

    protected static function e($v): string { return esc_html((string) $v); }

    /** Text written by the user: placeholders replaced after cleaning, with escaped values. */
    protected function rich(string $html): string
    {
        return strtr(Offer::clean_html($html), array_map([self::class, 'e'], $this->vars()));
    }

    protected function plain(string $text): string { return self::e(strtr($text, $this->vars())); }

    /** Puts an image file into the document without exposing paths to the HTML parser. */
    private function image(string $path, string $style): string
    {
        return $this->picture($path !== '' ? (string) @file_get_contents($path) : '', $style);
    }

    private function picture(string $data, string $style): string
    {
        if ($data === '') {
            return '';
        }
        $key = 'wo' . (++$this->images);
        $this->pdf->imageVars[$key] = $data;
        return '<img src="var:' . $key . '" style="' . $style . '">';
    }

    /** The same icons as in the report of the Joomla component. */
    const ICONS = [
        'calendar' => '<rect x="4" y="5.5" width="16" height="14" rx="2"/><path d="M8 3.5v4M16 3.5v4M4 9.5h16"/>',
        'receipt' => '<path d="M6 3.5h12v17l-2-1.4-2 1.4-2-1.4-2 1.4-2-1.4-2 1.4v-17Z"/><path d="M9 8h6M9 12h6M9 16h4"/>',
        'euro' => '<path d="M18 7.2A6.5 6.5 0 0 0 7.2 9.5M6 11h9M6 14h8.5M7.2 15.5A6.5 6.5 0 0 0 18 17"/>',
        'clock' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.2v5.1l3.5 2.1"/>',
        'wallet' => '<path d="M5 6.5h12.5a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-11a2 2 0 0 1 2-2h10"/><path d="M14.5 11h5v5h-5a2.5 2.5 0 0 1 0-5Z"/><circle cx="15.3" cy="13.5" r=".55"/>',
        'hourglass' => '<path d="M7 4h10M7 20h10M8 4c0 3.4 1.2 5.3 4 8-2.8 2.7-4 4.6-4 8M16 4c0 3.4-1.2 5.3-4 8 2.8 2.7 4 4.6 4 8"/><path d="M9.7 17.3h4.6"/>',
        'pin' => '<path d="M12 21c4.5-5 6.5-8 6.5-11a6.5 6.5 0 0 0-13 0c0 3 2 6 6.5 11Z"/><circle cx="12" cy="10" r="2.4"/>',
        'check' => '<circle cx="12" cy="12" r="8.5"/><path d="M8 12.3l2.8 2.8L16 9.5"/>',
        'alert' => '<path d="M12 4 21 19.5H3Z"/><path d="M12 10v4.2M12 16.8v.2"/>',
        'refresh' => '<path d="M19.5 11A7.8 7.8 0 0 0 5.6 7.4L4 9.2M4.5 13a7.8 7.8 0 0 0 13.9 3.6L20 14.8"/><path d="M4 4.8v4.4h4.4M20 19.2v-4.4h-4.4"/>',
        'database' => '<ellipse cx="12" cy="6" rx="7.5" ry="2.8"/><path d="M4.5 6v12c0 1.5 3.4 2.8 7.5 2.8s7.5-1.3 7.5-2.8V6M4.5 12c0 1.5 3.4 2.8 7.5 2.8s7.5-1.3 7.5-2.8"/>',
        'shield' => '<path d="M12 3.5 19 6v5.5c0 4.4-2.9 7.6-7 9-4.1-1.4-7-4.6-7-9V6Z"/><path d="M9 12l2.2 2.2L15.2 10"/>',
        'pulse' => '<path d="M3 12.5h4l2.5-7 4.5 13 2.5-6H21"/>',
        'server' => '<rect x="4" y="4" width="16" height="7" rx="1.5"/><rect x="4" y="13" width="16" height="7" rx="1.5"/><path d="M7.5 7.5h.1M7.5 16.5h.1M11 7.5h5M11 16.5h5"/>',
        'user' => '<circle cx="12" cy="8" r="3.8"/><path d="M4.8 20a7.2 7.2 0 0 1 14.4 0"/>',
        'globe' => '<circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17M12 3.5c2.4 2.5 3.6 5.3 3.6 8.5s-1.2 6-3.6 8.5c-2.4-2.5-3.6-5.3-3.6-8.5s1.2-6 3.6-8.5Z"/>',
        'tool' => '<path d="M14.5 6.5a4 4 0 0 1 5-1.2l-2.8 2.8 1.2 1.2 2.8-2.8a4 4 0 0 1-5.4 5L8.6 18.2a2 2 0 0 1-2.8-2.8l6.7-6.7a4 4 0 0 1 2-2.2Z"/>',
    ];

    /** Up to four figures side by side. @param array $figures label => [icon, value] */
    protected function boxes(array $figures): string
    {
        $cells = [];
        foreach ($figures as $label => [$icon, $value]) {
            $bg = ';background-color:#f4f6fa;vertical-align:middle;padding:4mm ';
            $cells[] = '<td style="width:14mm' . $bg . '0 4mm 4mm;border-left:0.8mm solid ' . $this->s['accent'] . '">' . $this->icon(self::ICONS[$icon], 9) . '</td>'
                . '<td style="width:' . round((178 - 4 * (count($figures) - 1)) / count($figures) - 14, 1) . 'mm' . $bg . '2mm 4mm 2mm"><span style="font-size:8pt;color:#475467">' . $label . '</span><br><span style="font-size:14pt;font-weight:bold;color:#101828">' . self::e($value) . '</span></td>';
        }
        return '<table style="margin-top:6mm;page-break-inside:avoid"><tr>' . implode('<td style="width:4mm"></td>', $cells) . '</tr></table>';
    }

    /** A small JPEG/PNG of a product photo; other formats and very large originals are converted once and cached. */
    /** Line icon in the main colour. */
    protected function icon(string $shapes, float $mm, string $colour = ''): string
    {
        $key = 'wo' . (++$this->images);
        $this->pdf->imageVars[$key] = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"><g fill="none" stroke="' . ($colour ?: $this->s['accent']) . '" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">' . $shapes . '</g></svg>';
        return '<img src="var:' . $key . '" style="width:' . $mm . 'mm;height:' . $mm . 'mm">';
    }

    private static function photo(int $id): string
    {
        $file = $id ? (string) get_attached_file($id) : '';
        if ($file === '' || !is_file($file)) {
            return '';
        }
        foreach (['woocommerce_thumbnail', 'medium'] as $size) {
            $m = image_get_intermediate_size($id, $size);
            if ($m && !empty($m['file']) && is_file(dirname($file) . '/' . $m['file'])) {
                $file = dirname($file) . '/' . $m['file'];
                break;
            }
        }
        $info = @getimagesize($file);
        if ($info && $info[0] <= 900 && $info[1] <= 900 && in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            return $file;
        }
        $cache = self::tmp() . '/img-' . md5($file . filemtime($file)) . '.jpg';
        if (!is_file($cache)) {
            $ed = wp_get_image_editor($file);
            if (is_wp_error($ed)) {
                return '';
            }
            $ed->resize(500, 500);
            if (is_wp_error($ed->save($cache, 'image/jpeg'))) {
                return '';
            }
        }
        return is_file($cache) ? $cache : '';
    }

    private function css(): string
    {
        $a = $this->s['accent']; $on = $this->s['on_accent'];
        $tint = self::tint($a, .14);
        return "body{font-family:geom;font-size:9.5pt;color:#1b2432;line-height:1.45}
p{margin:0 0 2.4mm}ul,ol{margin:0 0 2.4mm;padding-left:5mm}
.muted{color:#667085}.r{text-align:right}.c{text-align:center}
h2{font-size:12.5pt;font-weight:bold;margin:9mm 0 4mm;color:#101828;page-break-after:avoid}
h2 span{color:$a}
.rule{background:$a;height:1.6mm;font-size:1pt;line-height:1.6mm}
table{border-collapse:collapse;width:100%}
.meta td{padding:1.7mm 1mm;border-bottom:.2mm solid #cfd6e0;font-size:10.5pt;vertical-align:top}
.meta td.v{text-align:right;font-weight:bold}
.party td{vertical-align:top;font-size:9pt;line-height:1.5}
.items th{background:$a;color:$on;font-size:8.2pt;font-weight:bold;padding:3mm 2mm;text-align:left;vertical-align:middle}
.items td{padding:4.5mm 2mm;line-height:1.65;border-bottom:.2mm solid #dfe4ec;vertical-align:top;font-size:8.8pt}
.items th.r,.items td.r{text-align:right;white-space:nowrap}
.items th.c,.items td.c{text-align:center}
.box{border:.25mm solid $a;border-radius:2.5mm;page-break-inside:avoid}
.box .t{background:$a;color:$on;font-weight:bold;font-size:10.5pt;padding:2.8mm 4mm;border-radius:2.2mm 2.2mm 0 0}
.box td{padding:2.8mm 4mm;font-size:9.4pt;text-align:left;border-bottom:.2mm solid #dfe4ec}
.box .h{background:#f4f6fa}
.box .h td{font-size:8.6pt;font-weight:bold;color:#344054}
.box .b td{font-size:8.8pt}
.box td.r{text-align:right;white-space:nowrap}
.box .last td{border-bottom:0}
.box .g{background:$tint;border-radius:0 0 2.2mm 2.2mm}
.box .g td{border:0;font-weight:bold;font-size:11.5pt;padding:3.2mm 4mm;color:#101828}";
    }

    private function header(): string
    {
        $logo = $this->image(Settings::logo_path('logo'), 'height:10mm;max-width:60mm');
        $left = $logo ?: '<b style="font-size:11pt;color:' . $this->s['accent'] . '">' . self::e($this->s['company']) . '</b>';
        return '<table style="border-bottom:.25mm solid #b9c2cf"><tr><td style="padding-bottom:2mm;vertical-align:bottom">' . $left . '</td><td class="r muted" style="padding-bottom:2mm;vertical-align:bottom;font-size:8.4pt">' . self::e($this->label()) . '</td></tr></table>';
    }

    private function footer(): string
    {
        $s = $this->s;
        $text = $s['footer'] !== '' ? $this->plain($s['footer']) : self::e(implode(' · ', array_filter([$s['company'], $s['phone'], $s['email'], $s['website']])));
        return '<table style="border-top:.35mm solid #1b2432"><tr><td class="muted" style="font-size:8pt;padding-top:2mm">' . $text . '</td><td style="width:13mm;background:' . $s['accent'] . ';color:' . $s['on_accent'] . ';text-align:center;padding:1.6mm 0;font-size:10pt">{PAGENO}</td></tr></table>';
    }

    /** The business in up to four lines. */
    private function company(): string
    {
        $s = $this->s;
        $lines = [$s['activity'], self::joined([preg_replace('/\s*\R\s*/u', ', ', trim($s['address'])), $s['vat_no'] !== '' ? 'ΑΦΜ: ' . $s['vat_no'] : '']), self::joined([$s['phone'], $s['email'], $s['website']])];
        return '<b style="font-size:11pt">' . self::e($s['company']) . '</b>' . implode('', array_map(static fn($l) => '<br>' . self::e($l), array_filter($lines, 'strlen')));
    }

    private static function joined(array $parts): string { return implode('  ·  ', array_filter($parts, 'strlen')); }

    private function meta(): string
    {
        $c = $this->o['customer'];
        return $this->facts_table($this->facts() + ['Πελάτης' => $c['name'], 'ΑΦΜ' => $c['vat_no'], 'Υπεύθυνος επικοινωνίας' => $c['contact'], 'Διεύθυνση' => $c['address'], 'Τηλέφωνο' => $c['phone'], 'Email' => $c['email']]);
    }

    protected function facts_table(array $rows): string
    {
        $h = '<table class="meta">';
        foreach (array_filter($rows, 'strlen') as $k => $v) {
            $h .= '<tr><td style="width:38%">' . $k . '</td><td class="v">' . self::e($v) . '</td></tr>';
        }
        return $h . '</table>';
    }

    private function title(): string
    {
        [$title, $sub] = $this->heading();
        return '<div style="font-size:22pt;font-weight:bold;line-height:1.25;color:#101828">' . $title . ($sub !== '' ? '<br><span style="font-size:15pt;font-weight:normal">' . self::e($sub) . '</span>' : '') . '</div>';
    }

    /** First page, in the design chosen in the settings. */
    private function cover(): void
    {
        $c = $this->o['customer']; $s = $this->s; $pdf = $this->pdf;
        $d = Cover::design(Cover::style());
        [$title, $sub] = $this->heading();
        $colours = ['{a}' => $s['accent'], '{o}' => $s['on_accent'], '{t}' => self::tint($s['accent'], .22)];
        $pdf->imageVars['cover'] = Cover::svg(strtr($d['art'], $colours));
        $pdf->Image('var:cover', 0, 0, 210, 297, 'svg', '', true, false);
        // Boxes that are too full shrink instead of running over.
        $put = static function (string $place, string $html) use ($pdf, $d, $colours): void {
            [$x, $y, $w, $h, $align, $colour] = $d[$place];
            if ($html !== '') {
                $pdf->WriteFixedPosHTML('<div style="text-align:' . $align . ';color:' . strtr($colour, $colours) . '">' . $html . '</div>', $x, $y, $w, $h, 'auto');
            }
        };
        // Margins are not kept in fixed boxes; empty blocks are.
        $gap = static fn(float $mm): string => '<div style="height:' . $mm . 'mm;font-size:1pt;line-height:1"></div>';
        $logo = $this->image(Settings::logo_path('logo'), 'height:' . (float) $s['logo_mm'] . 'mm;max-width:' . min(100, $d['logo'][2] - 2) . 'mm');
        $put('logo', $logo ?: '<b style="font-size:20pt">' . self::e($s['company']) . '</b>');
        $put('company', '<div style="font-size:8.4pt;line-height:1.7">' . $this->company() . '</div>');
        $put('title', '<div style="font-size:21pt;font-weight:bold;line-height:1.2">' . $title . '</div>'
            . ($sub !== '' ? $gap(2) . '<div style="font-size:12.5pt;line-height:1.4;color:' . strtr($d['title'][6], $colours) . '">' . self::e($sub) . '</div>' : ''));
        $vat = $c['vat_no'] !== '' ? 'ΑΦΜ: ' . $c['vat_no'] : '';
        $wide = $d['to'][2] > 60;
        $lines = array_filter([$c['contact'], ...(!$wide || mb_strlen($c['address']) > 34 ? [$c['address'], $vat] : [self::joined([$c['address'], $vat])]), ...($wide ? [self::joined([$c['phone'], $c['email']])] : [$c['phone'], $c['email']])], 'strlen');
        if ($c['name'] !== '' || $lines) {
            $put('to', '<div style="font-size:8.6pt">Προς</div>' . $gap(1) . '<div style="font-size:16pt;font-weight:bold;line-height:1.25">' . self::e($c['name']) . '</div>' . $gap(2.5)
                . '<div style="font-size:9.4pt;line-height:1.7">' . implode('<br>', array_map(static fn($l) => self::e($l), $lines)) . '</div>');
        }
        $facts = array_filter($this->facts(), 'strlen');
        // Details in one centred line share the width; the others keep their columns.
        $cols = $d['cols'] === 4 ? max(1, count($facts)) : $d['cols'];
        $cell = 'color:' . strtr($d['facts'][5], $colours) . ';text-align:' . $d['facts'][4] . ';width:' . round($d['facts'][2] / $cols - 1, 1) . 'mm;padding:0 ' . ($d['facts'][4] === 'center' ? '0' : '2mm') . ' 7mm 0;vertical-align:top;font-size:12pt;font-weight:bold;line-height:1.5';
        $cells = [];
        foreach ($facts as $k => $v) {
            $cells[] = '<td style="' . $cell . '"><span style="font-size:8.6pt;font-weight:normal">' . $k . '</span><br>' . self::e($v) . '</td>';
        }
        $rows = '';
        foreach (array_chunk($cells, $cols) as $row) {
            $rows .= '<tr>' . implode('', array_pad($row, $cols, '<td style="' . $cell . '"></td>')) . '</tr>';
        }
        $put('facts', $rows === '' ? '' : '<table style="width:' . ($d['facts'][2] - $cols * 1) . 'mm">' . $rows . '</table>');
    }

    /** The first page alone, with sample details, to try a design. */
    public static function sample_cover(): string
    {
        $me = new static(array_merge(Offer::blank(), ['number' => '2026-001', 'code' => 'PRJ-10', 'title' => 'Τίτλος έργου', 'cover' => 1, 'customer' => ['name' => 'Παράδειγμα ΑΕ', 'vat_no' => '099999999',
            'contact' => 'Μαρία Παπαδοπούλου', 'address' => 'Ερμού 10, Αθήνα', 'phone' => '210 1234567', 'email' => 'info@example.com']]));
        $me->pdf->AddPageByArray(['margin-top' => 16, 'margin-bottom' => 10]);
        $me->cover();
        return $me->pdf->Output('', 'S');
    }

    /** A colour mixed with white. */
    public static function tint(string $c, float $part): string
    {
        $c = strlen($c) === 4 ? '#' . $c[1] . $c[1] . $c[2] . $c[2] . $c[3] . $c[3] : $c;
        return vsprintf('#%02x%02x%02x', array_map(static fn($x) => (int) round(255 - (255 - hexdec($x)) * $part), str_split(substr($c, 1), 2)));
    }

    /**
     * Takes the product attributes ("Label: value" lists) out of a description and returns them as a
     * specification tables. Other lists stay in the text.
     * @return array{0:string,1:string[]} remaining text, tables
     */
    private function specs(string $html): array
    {
        $specs = [];
        $rest = (string) preg_replace_callback('#<ul>(.*?)</ul>#s', static function (array $m) use (&$specs): string {
            preg_match_all('#<li>(.*?)</li>#s', $m[1], $li);
            $found = [];
            foreach ($li[1] as $item) {
                if (!preg_match('#^\s*<(strong|b)>\s*([^<]*?)\s*:\s*</\1>\s*(.+)$#su', $item, $x)) {
                    return $m[0];
                }
                $found[] = [$x[2], $x[3]];
            }
            array_push($specs, ...$found);
            return '';
        }, $html);
        return [$rest, $this->spec_tables($specs)];
    }

    /** The attribute list in the columns, style and size of the settings, cut in pieces so that it can continue on the next page. */
    private function spec_tables(array $specs): array
    {
        $cols = (int) $this->s['spec_cols'];
        $divider = $this->s['spec_style'] === 'divider';
        $large = $this->s['spec_size'] === 'large';
        // Widths in mm: with percentages every table would settle on slightly different columns.
        $full = 167;
        $gap = 6;
        $width = ($full - $gap * ($cols - 1)) / $cols;
        $label = $width * ($cols === 1 ? 0.3 : 0.4);
        $td = static fn(float $w, string $css, string $html): string => '<td style="border:0;vertical-align:top;line-height:1.35;width:' . round($w, 2) . 'mm;' . $css . '">' . $html . '</td>';
        $font = 'font-size:' . ($large ? '9pt' : '7.6pt') . ';';
        $pad = 'padding:' . ($divider ? ($large ? '1.7mm' : '0.8mm') : ($large ? '1.1mm' : '0.45mm')) . ' 0;';
        $line = $divider ? 'border-bottom:0.15mm solid #d5dce6;' : '';
        $empty = 'padding:0;font-size:2pt;';
        $mark = $this->s['spec_style'] === 'square' ? '&#9642;' : '&bull;';
        $cell = function (?array $s) use ($td, $divider, $cols, $width, $label, $font, $pad, $line, $empty, $mark): string {
            if ($divider) {
                return $s
                    ? $td($label, $font . $pad . $line . 'color:#667085;', $s[0]) . $td($width - $label, $font . $pad . $line . 'font-weight:bold;color:#1b2432;text-align:' . ($cols === 1 ? 'left' : 'right') . ';', $s[1])
                    : $td($label, $empty, '&nbsp;') . $td($width - $label, $empty, '&nbsp;');
            }
            return $s
                ? $td(3.5, $font . $pad . 'color:' . $this->s['accent'] . ';', $mark) . $td($width - 3.5, $font . $pad . 'color:#475467;', $s[0] . ': <b style="color:#1b2432">' . $s[1] . '</b>')
                : $td(3.5, $empty, '&nbsp;') . $td($width - 3.5, $empty, '&nbsp;');
        };
        $tables = [];
        $rows = '';
        $lines = 0;
        $groups = array_chunk($specs, $cols);
        foreach ($groups as $n => $group) {
            $row = [];
            for ($c = 0; $c < $cols; $c++) {
                $row[] = $cell($group[$c] ?? null);
            }
            $rows .= '<tr>' . implode($td($gap, $empty, '&nbsp;'), $row) . '</tr>';
            $lines += max(array_map(static fn($s) => 1 + intdiv(mb_strlen(strip_tags($s[1])), intdiv(70, $cols)), $group));
            if ($lines >= 4 || $n === count($groups) - 1) {
                $tables[] = '<table style="width:' . $full . 'mm;table-layout:fixed">' . $rows . '</table>';
                $rows = '';
                $lines = 0;
            }
        }
        return $tables;
    }

    private function items(array $t): string
    {
        $o = $this->o;
        if (!$o['items']) {
            return '';
        }
        $disc = (bool) array_filter(array_column($o['items'], 'disc'));
        $photos = [];
        if ($o['show_images']) {
            foreach ($o['items'] as $k => $i) {
                $photos[$k] = $this->image(self::photo($i['img']), 'width:20mm;max-height:24mm');
            }
        }
        $img = (bool) array_filter($photos);
        $mode = $o['incl'] ? 'με ΦΠΑ' : 'προ ΦΠΑ';
        $mixed = count($t['rates']) > 1;
        $head = '<table class="items" repeat_header="1"><thead><tr><th class="c" style="width:7mm">#</th>' . ($img ? '<th style="width:23mm"></th>' : '') . '<th>Προϊόν / περιγραφή</th><th class="r" style="width:14mm">Ποσ.</th><th class="r" style="width:21mm">Τιμή<br>' . $mode . '</th>'
            . ($disc ? '<th class="r" style="width:15mm">Έκπτ.</th>' : '') . ($mixed ? '<th class="r" style="width:10mm">ΦΠΑ</th>' : '') . '<th class="r" style="width:23mm">Σύνολο<br>' . $mode . '</th></tr></thead><tbody>';
        $h = $head;
        $last = count($o['items']) - 1;
        $cols = 5 + ($img ? 1 : 0) + ($disc ? 1 : 0) + ($mixed ? 1 : 0);
        foreach ($o['items'] as $k => $i) {
            $name = self::e($i['name'] !== '' ? $i['name'] : '—');
            if ($o['show_links'] && $i['url'] !== '') {
                $name = '<a href="' . esc_url($i['url']) . '" style="color:#101828">' . $name . '</a>';
            }
            [$desc, $specs] = $o['show_desc'] ? $this->specs($this->rich($i['desc'])) : ['', []];
            // Attributes and note go under photo and title, over the full width.
            $under = $specs;
            if (trim($i['note'] ?? '') !== '') {
                $under[] = '<table style="width:100%"><tr><td style="border:0;border-left:0.8mm solid ' . $this->s['accent'] . ';background-color:#f4f6fa;padding:2.8mm 4mm;font-size:8.8pt;line-height:1.5;color:#344054"><b>Σημείωση:</b> ' . nl2br(self::e($i['note'])) . '</td></tr></table>';
            }
            // The distance to the next product: half above and half under the dividing line, up to 9 mm.
            $space = static fn(int $n): float => $n < 1 || $n > $last || $o['items'][$n]['brk'] ?? 0 ? 2 * 4.5 : (float) ($o['items'][$n]['gap'] ?? Offer::GAP);
            $top = 'padding-top:' . min(4.5, $space($k) / 2) . 'mm';
            $end = 'padding-bottom:' . min(4.5, $space($k + 1) / 2) . 'mm';
            if ($k && !empty($i['brk'])) {
                $h .= '</tbody></table><pagebreak />' . $head;
            }
            // Larger distances are thin empty rows, so that what does not fit on the page is mostly left behind.
            for ($more = $space($k) - 9; $more > 0; $more -= 4) {
                $h .= '<tr><td colspan="' . $cols . '" style="border:0;padding:0;font-size:1pt;line-height:1;height:' . min(4, $more) . 'mm"></td></tr>';
            }
            // The number spans the product and the first row under it, which keeps the two on one page.
            $span = $under ? ' rowspan="2" style="' . $top . (count($under) > 1 ? ';border-bottom:0' : '') . '"' : ' style="' . $top . ';' . $end . '"';
            $open = ' style="' . $top . ';' . ($under ? 'border-bottom:0;padding-bottom:2mm' : $end) . '"';
            $h .= '<tr><td class="c muted"' . $span . '>' . ($k + 1) . '</td>' . ($img ? '<td' . $open . '>' . $photos[$k] . '</td>' : '') . '<td' . $open . '><span style="font-weight:bold;font-size:9.6pt;color:#101828">' . $name . '</span>'
                . ($o['show_sku'] && $i['sku'] !== '' ? '<div style="font-size:8.4pt;color:#667085;margin-top:1mm">Κωδ.: ' . self::e($i['sku']) . '</div>' : '')
                . (trim($desc) !== '' ? '<div style="font-size:8.6pt;line-height:1.5;color:#475467;margin-top:1.5mm">' . $desc . '</div>' : '') . '</td>'
                . '<td class="r"' . $open . '>' . Offer::num($i['qty']) . ($i['unit'] !== '' ? ' ' . self::e($i['unit']) : '') . '</td><td class="r"' . $open . '>' . Offer::money($i['price']) . '</td>'
                . ($disc ? '<td class="r"' . $open . '>' . ($i['disc'] > 0 ? '-' . Offer::num($i['disc']) . '%' : '—') . '</td>' : '') . ($mixed ? '<td class="r"' . $open . '>' . Offer::num($i['vat']) . '%</td>' : '')
                . '<td class="r"' . $open . '><b>' . Offer::money($t['lines'][$k]) . '</b></td></tr>';
            foreach ($under as $n => $table) {
                $more = $n < count($under) - 1 ? ';border-bottom:0;padding-bottom:0' : ';' . $end;
                $style = ' style="padding-top:' . ($n >= count($specs) ? '3mm' : '0') . $more . '"';
                $h .= '<tr>' . ($n ? '<td' . $style . '></td>' : '') . '<td colspan="' . ($cols - 1) . '"' . $style . '>' . $table . '</td></tr>';
            }
        }
        $h .= '</tbody></table>';
        $sum = $t['discount'] > 0 ? ['Αρχική αξία (' . $mode . ')' => Offer::money($t['before']), 'Έκπτωση' => '-' . Offer::money($t['discount'])] : [];
        $sum['Καθαρή αξία'] = Offer::money($t['net']);
        foreach ($t['rates'] as $r) {
            $sum['ΦΠΑ ' . Offer::num($r['rate']) . '%'] = Offer::money($r['vat']);
        }
        return $h . $this->totals($sum, $t['gross']);
    }

    protected function totals(array $rows, float $gross): string
    {
        $row = static fn(string $l, string $v): string => '<tr><td>' . $l . '</td><td class="r">' . $v . '</td></tr>';
        return $this->box('sum') . '<div class="t">Οικονομική σύνοψη</div><table>' . implode('', array_map($row, array_keys($rows), $rows)) . '</table><div class="g"><table>' . $row('Τελικό σύνολο', Offer::money($gross)) . '</table></div></div>';
    }

    /** Opens the frame of the totals or the banks, on a new page or at the chosen distance. */
    private function box(string $which): string
    {
        $o = $this->o;
        // Without a payment text the break goes before the heading of the banks, in build().
        $break = $o[$which . '_brk'] && ($which !== 'banks' || $this->rich($o['payment']) !== '');
        return ($break ? '<pagebreak />' : '') . '<div class="box" style="margin-top:' . ($o[$which . '_brk'] ? 0 : (float) $o[$which . '_gap']) . 'mm">';
    }

    protected function banks(): string
    {
        $row = static fn(array $c, string $class = ''): string => '<tr' . $class . '><td style="width:40mm">' . $c[0] . '</td><td style="width:66mm;white-space:nowrap">' . $c[1] . '</td><td style="width:71mm">' . $c[2] . '</td></tr>';
        $rows = '';
        $last = count($this->s['banks']) - 1;
        foreach (array_values($this->s['banks']) as $n => $b) {
            $rows .= $row(['<b>' . self::e($b['name']) . '</b>', self::e(trim(chunk_split(preg_replace('/\s+/', '', $b['iban']), 4, ' '))), self::e($b['beneficiary'])], $n === $last ? ' class="last"' : '');
        }
        // The column titles stand in their own block: mPDF paints the background of header cells over the title above them.
        return $rows === '' ? '' : $this->box('banks') . '<div class="t">Τράπεζες / Λογαριασμοί</div><div class="h"><table>' . $row(['Τράπεζα', 'IBAN', 'Δικαιούχος']) . '</table></div><div class="b"><table>' . $rows . '</table></div></div>';
    }

    private function build(): string
    {
        $o = $this->o; $pdf = $this->pdf;
        $pdf->WriteHTML($this->css(), \WooOffersLib\Mpdf\HTMLParserMode::HEADER_CSS);
        if ($mark = Settings::logo_path('watermark')) {
            // Fitted in a 120 x 120 mm box in the middle of the page.
            [$w, $h] = getimagesize($mark) ?: [1, 1];
            $scale = 120 / max($w, $h, 1);
            $pdf->SetWatermarkImage($mark, $this->s['watermark_opacity'] / 100, [$w * $scale, $h * $scale]);
            $pdf->watermarkImgBehind = true;
            $pdf->showWatermarkImage = true;
        }
        $header = $this->header();
        if ($o['cover']) {
            $mark = $pdf->showWatermarkImage;
            $pdf->showWatermarkImage = false;
            $pdf->AddPageByArray(['margin-top' => 16, 'margin-bottom' => 10]);
            $this->cover();
            $pdf->SetHTMLHeader($header);
            $pdf->AddPageByArray(['margin-top' => 28, 'margin-bottom' => 24]);
            $pdf->showWatermarkImage = $mark;
            $pdf->SetHTMLFooter($this->footer());
        } else {
            $pdf->SetHTMLFooter($this->footer());
            // Without a cover the first page opens with the letterhead; the running header starts on page 2.
            $pdf->AddPageByArray(['margin-top' => 14, 'margin-bottom' => 24]);
            $pdf->SetHTMLHeader($header);
            $logo = $this->image(Settings::logo_path('logo'), 'height:' . (float) $this->s['logo_mm'] . 'mm;max-width:80mm');
            $pdf->WriteHTML('<table class="party"><tr><td>' . $logo . '</td><td class="r" style="width:55%">' . $this->company() . '</td></tr></table><div class="rule" style="margin:4mm 0 6mm">&nbsp;</div>' . $this->title() . '<div style="height:3mm"></div>' . $this->meta());
            $pdf->tMargin = $pdf->orig_tMargin = 28;
        }
        $pdf->WriteHTML($this->body() ?: '<p></p>');
        return $pdf->Output('', 'S');
    }

    protected function section(string $title, string $body): string
    {
        return $body === '' ? '' : '<h2><span>' . (++$this->sections) . '.</span> ' . $title . '</h2>' . $body;
    }

    protected function body(): string
    {
        $o = $this->o;
        // A break before the very first product takes its heading along, when something precedes it on the page.
        $first = !empty($o['items'][0]['brk']) && (!$o['cover'] || trim($this->rich($o['intro'])) !== '');
        $banks = $o['show_banks'] ? $this->banks() : '';
        $payment = $this->rich($o['payment']);
        $html = $this->section('Εισαγωγή', $this->rich($o['intro'])) . ($first ? '<pagebreak />' : '') . $this->section('Προϊόντα και τιμές', $this->items(Offer::totals($o)))
            . ($banks !== '' && $payment === '' && $o['banks_brk'] ? '<pagebreak />' : '') . $this->section('Τρόπος πληρωμής', $payment . $banks) . $this->section('Όροι προσφοράς', $this->rich($o['terms']));
        if ($sig = $this->picture(Settings::signature(), 'max-width:60mm;max-height:38mm')) {
            $html .= '<div style="text-align:right;margin-top:8mm;page-break-inside:avoid">' . $sig . '</div>';
        }
        return $html;
    }
}
