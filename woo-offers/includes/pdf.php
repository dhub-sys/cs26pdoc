<?php
namespace WooOffers;

defined('ABSPATH') || exit;

use WooOffersLib\Mpdf\Mpdf;

/** Builds the A4 document of an offer. */
final class Pdf
{
    private Mpdf $pdf;
    private array $o;
    private array $s;
    private int $images = 0;

    /** Private working folder of mPDF (font metrics, temporary images; never finished offers). */
    private static function tmp(): string
    {
        $dir = wp_get_upload_dir()['basedir'] . '/woo-offers-cache';
        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
            file_put_contents($dir . '/.htaccess', "Require all denied\n");
            file_put_contents($dir . '/index.html', '');
        }
        return $dir;
    }

    public static function filename(array $o): string
    {
        return trim(preg_replace('#[\\\\/:*?"<>|\x00-\x1f]+#u', '-', 'Προσφορά ' . $o['number'] . ' - ' . $o['customer']['name']), ' -.') . '.pdf';
    }

    public static function render(array $o): string { return (new self($o))->build(); }

    private function __construct(array $o)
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
        $this->pdf->SetTitle('Προσφορά ' . $o['number']);
        $this->pdf->SetAuthor((string) $this->s['company']);
        $this->pdf->SetCreator('Woo Offers');
    }

    private static function e($v): string { return esc_html((string) $v); }

    /** Text written by the user: placeholders replaced after cleaning, with escaped values. */
    private function rich(string $html): string
    {
        return strtr(Offer::clean_html($html), array_map([self::class, 'e'], Offer::vars($this->o)));
    }

    private function plain(string $text): string { return self::e(strtr($text, Offer::vars($this->o))); }

    /** Puts an image file into the document without exposing paths to the HTML parser. */
    private function image(string $path, string $style): string
    {
        $data = $path !== '' ? @file_get_contents($path) : false;
        if (!$data) {
            return '';
        }
        $key = 'wo' . (++$this->images);
        $this->pdf->imageVars[$key] = $data;
        return '<img src="var:' . $key . '" style="' . $style . '">';
    }

    /** A small JPEG/PNG of a product photo; other formats and very large originals are converted once and cached. */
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
        return "body{font-family:geom;font-size:9.5pt;color:#1b2432;line-height:1.45}
p{margin:0 0 2.4mm}ul,ol{margin:0 0 2.4mm;padding-left:5mm}
.muted{color:#667085}.r{text-align:right}.c{text-align:center}
h2{font-size:12.5pt;font-weight:bold;margin:7mm 0 3mm;color:#101828;page-break-after:avoid}
h2 span{color:$a}
.rule{background:$a;height:1.6mm;font-size:1pt;line-height:1.6mm}
table{border-collapse:collapse;width:100%}
.meta td{padding:1.7mm 1mm;border-bottom:.2mm solid #cfd6e0;font-size:10.5pt;vertical-align:top}
.meta td.v{text-align:right;font-weight:bold}
.party td{vertical-align:top;font-size:9pt;line-height:1.5}
.items th{background:$a;color:$on;font-size:8.2pt;font-weight:bold;padding:2.2mm 1.8mm;text-align:left;vertical-align:middle}
.items td{padding:2.6mm 1.8mm;border-bottom:.2mm solid #dfe4ec;vertical-align:top;font-size:8.8pt}
.items th.r,.items td.r{text-align:right;white-space:nowrap}
.items th.c,.items td.c{text-align:center}
.sum td{padding:1.8mm 3mm;border-bottom:.2mm solid #e4e9f1;font-size:9.4pt}
.sum td.r{white-space:nowrap}
.sum .g td{background:$a;color:$on;font-weight:bold;font-size:11.5pt;border:0;padding:2.6mm 3mm}
.banks th{background:#f1f4f9;text-align:left;font-size:8.4pt;padding:2mm 2.4mm;color:#344054}
.banks td{padding:2mm 2.4mm;border-bottom:.2mm solid #e4e9f1;font-size:8.8pt}";
    }

    private function header(): string
    {
        $logo = $this->image(Settings::logo_path('logo'), 'height:10mm;max-width:60mm');
        $left = $logo ?: '<b style="font-size:11pt;color:' . $this->s['accent'] . '">' . self::e($this->s['company']) . '</b>';
        $right = 'Προσφορά ' . self::e($this->o['number']) . ($this->o['title'] !== '' ? ' · ' . self::e($this->o['title']) : '');
        return '<table style="border-bottom:.25mm solid #b9c2cf"><tr><td style="padding-bottom:2mm;vertical-align:bottom">' . $left . '</td><td class="r muted" style="padding-bottom:2mm;vertical-align:bottom;font-size:8.4pt">' . $right . '</td></tr></table>';
    }

    private function footer(): string
    {
        $s = $this->s;
        $text = $s['footer'] !== '' ? $this->plain($s['footer']) : self::e(implode(' · ', array_filter([$s['company'], $s['phone'], $s['email'], $s['website']])));
        return '<table style="border-top:.35mm solid #1b2432"><tr><td class="muted" style="font-size:8pt;padding-top:2mm">' . $text . '</td><td style="width:13mm;background:' . $s['accent'] . ';color:' . $s['on_accent'] . ';text-align:center;padding:1.6mm 0;font-size:10pt">{PAGENO}</td></tr></table>';
    }

    private function company(): string
    {
        $s = $this->s;
        $line = static fn(string $label, string $v): string => $v !== '' ? '<br>' . $label . self::e($v) : '';
        return '<b style="font-size:11pt">' . self::e($s['company']) . '</b>' . $line('', $s['activity']) . ($s['address'] !== '' ? '<br>' . nl2br(self::e($s['address'])) : '')
            . $line('ΑΦΜ: ', $s['vat_no']) . $line('Τηλ.: ', $s['phone']) . $line('', $s['email']) . $line('', $s['website']);
    }

    private function meta(): string
    {
        $o = $this->o; $c = $o['customer'];
        $rows = ['Αρ. προσφοράς' => $o['number'], 'Ημερομηνία' => Offer::dmy($o['offer_date']), 'Ισχύει έως' => Offer::dmy($o['valid_until']),
            'Πελάτης' => $c['name'], 'ΑΦΜ' => $c['vat_no'], 'Υπεύθυνος επικοινωνίας' => $c['contact'], 'Διεύθυνση' => $c['address'],
            'Τηλέφωνο' => $c['phone'], 'Email' => $c['email']];
        $h = '<table class="meta">';
        foreach (array_filter($rows, 'strlen') as $k => $v) {
            $h .= '<tr><td style="width:38%">' . $k . '</td><td class="v">' . self::e($v) . '</td></tr>';
        }
        return $h . '</table>';
    }

    private function title(string $align): string
    {
        $o = $this->o;
        return '<div style="text-align:' . $align . ';font-size:22pt;font-weight:bold;line-height:1.25;color:#101828">' . ($this->plain($o['doc_title']) ?: 'Προσφορά')
            . ($o['title'] !== '' ? '<br><span style="font-size:15pt;font-weight:normal">' . self::e($o['title']) . '</span>' : '') . '</div>';
    }

    private function cover(): string
    {
        $logo = $this->image(Settings::logo_path('logo'), 'height:' . (float) $this->s['logo_mm'] . 'mm;max-width:90mm');
        return '<div style="text-align:right;height:46mm">' . ($logo ?: '<b style="font-size:22pt;color:' . $this->s['accent'] . '">' . self::e($this->s['company']) . '</b>') . '</div>'
            . '<div style="height:18mm"></div>' . $this->title('right') . '<div class="rule" style="margin:5mm 0 16mm">&nbsp;</div>' . $this->meta()
            . '<div style="position:absolute;right:16mm;bottom:32mm;width:120mm;text-align:right;font-size:10pt;line-height:1.5">' . $this->company() . '</div>';
    }

    /**
     * Takes the product attributes ("Label: value" lists) out of a description and returns them as a
     * two-column specification table with dividers. Other lists stay in the text.
     * @return array{0:string,1:string} remaining text, table
     */
    private static function specs(string $html): array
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
        if (!$specs) {
            return [$html, ''];
        }
        $line = 'border:0;border-bottom:0.15mm solid #d5dce6;padding:1mm 0;font-size:8.1pt;vertical-align:top;';
        $pair = static fn(?array $s): string => $s
            ? '<td style="' . $line . 'width:18%;color:#667085">' . $s[0] . '</td><td style="' . $line . 'width:29%;text-align:right;font-weight:bold;color:#1b2432">' . $s[1] . '</td>'
            : '<td style="border:0;padding:0;font-size:2pt;width:18%">&nbsp;</td><td style="border:0;padding:0;font-size:2pt;width:29%">&nbsp;</td>';
        if (count($specs) === 1) {
            return [$rest, '<table style="width:47%"><tr>' . str_replace(['width:18%', 'width:29%'], ['width:38%', 'width:62%'], $pair($specs[0])) . '</tr></table>'];
        }
        $rows = '';
        foreach (array_chunk($specs, 2) as $two) {
            $rows .= '<tr>' . $pair($two[0]) . '<td style="border:0;padding:0;font-size:2pt;width:6%">&nbsp;</td>' . $pair($two[1] ?? null) . '</tr>';
        }
        return [$rest, '<table style="width:100%">' . $rows . '</table>'];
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
        $h = '<table class="items" repeat_header="1"><thead><tr><th class="c" style="width:7mm">#</th>' . ($img ? '<th style="width:23mm"></th>' : '') . '<th>Προϊόν / περιγραφή</th><th class="r" style="width:14mm">Ποσ.</th><th class="r" style="width:21mm">Τιμή<br>' . $mode . '</th>'
            . ($disc ? '<th class="r" style="width:15mm">Έκπτ.</th>' : '') . ($mixed ? '<th class="r" style="width:10mm">ΦΠΑ</th>' : '') . '<th class="r" style="width:23mm">Σύνολο<br>' . $mode . '</th></tr></thead><tbody>';
        foreach ($o['items'] as $k => $i) {
            $name = self::e($i['name'] !== '' ? $i['name'] : '—');
            if ($o['show_links'] && $i['url'] !== '') {
                $name = '<a href="' . esc_url($i['url']) . '" style="color:#101828">' . $name . '</a>';
            }
            [$desc, $specs] = $o['show_desc'] ? self::specs($this->rich($i['desc'])) : ['', ''];
            // The attributes get a second row under the product; number and photo span both, which keeps them on one page.
            $span = $specs !== '' ? ' rowspan="2"' : '';
            $open = $specs !== '' ? ' style="border-bottom:0"' : '';
            $h .= '<tr><td class="c muted"' . $span . '>' . ($k + 1) . '</td>' . ($img ? '<td' . $span . '>' . $photos[$k] . '</td>' : '') . '<td' . $open . '><span style="font-weight:bold;font-size:9.6pt;color:#101828">' . $name . '</span>'
                . ($o['show_sku'] && $i['sku'] !== '' ? '<br><span style="font-size:8.1pt;color:#667085">Κωδ.: ' . self::e($i['sku']) . '</span>' : '')
                . (trim($desc) !== '' ? '<div style="font-size:8.1pt;color:#475467">' . $desc . '</div>' : '') . '</td>'
                . '<td class="r"' . $open . '>' . Offer::num($i['qty']) . ($i['unit'] !== '' ? ' ' . self::e($i['unit']) : '') . '</td><td class="r"' . $open . '>' . Offer::money($i['price']) . '</td>'
                . ($disc ? '<td class="r"' . $open . '>' . ($i['disc'] > 0 ? '-' . Offer::num($i['disc']) . '%' : '—') . '</td>' : '') . ($mixed ? '<td class="r"' . $open . '>' . Offer::num($i['vat']) . '%</td>' : '')
                . '<td class="r"' . $open . '><b>' . Offer::money($t['lines'][$k]) . '</b></td></tr>'
                . ($specs !== '' ? '<tr><td colspan="' . (4 + ($disc ? 1 : 0) + ($mixed ? 1 : 0)) . '" style="padding-top:0">' . $specs . '</td></tr>' : '');
        }
        $h .= '</tbody></table>';
        $row = static fn(string $l, string $v, string $c = ''): string => '<tr' . ($c ? ' class="' . $c . '"' : '') . '><td>' . $l . '</td><td class="r">' . $v . '</td></tr>';
        $sum = '';
        if ($t['discount'] > 0) {
            $sum .= $row('Αρχική αξία (' . $mode . ')', Offer::money($t['before'])) . $row('Έκπτωση', '-' . Offer::money($t['discount']));
        }
        $sum .= $row('Καθαρή αξία', Offer::money($t['net']));
        foreach ($t['rates'] as $r) {
            $sum .= $row('ΦΠΑ ' . Offer::num($r['rate']) . '%', Offer::money($r['vat']));
        }
        return $h . '<div style="page-break-inside:avoid;margin-top:5mm"><table><tr><td style="width:46%"></td><td><table class="sum">' . $sum . $row('Τελικό σύνολο', Offer::money($t['gross']), 'g') . '</table></td></tr></table></div>';
    }

    private function banks(): string
    {
        $rows = '';
        foreach ($this->s['banks'] as $b) {
            $rows .= '<tr><td><b>' . self::e($b['name']) . '</b></td><td style="white-space:nowrap">' . self::e(trim(chunk_split(preg_replace('/\s+/', '', $b['iban']), 4, ' '))) . '</td><td>' . self::e($b['beneficiary']) . '</td></tr>';
        }
        return $rows === '' ? '' : '<table class="banks" style="page-break-inside:avoid;margin-top:4mm"><thead><tr><th>Τράπεζα</th><th>IBAN</th><th>Δικαιούχος</th></tr></thead><tbody>' . $rows . '</tbody></table>';
    }

    private function build(): string
    {
        $o = $this->o; $pdf = $this->pdf;
        $t = Offer::totals($o);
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
        $pdf->SetHTMLFooter($this->footer());
        if ($o['cover']) {
            $pdf->AddPageByArray(['margin-top' => 16, 'margin-bottom' => 24]);
            $pdf->WriteHTML($this->cover());
            $pdf->SetHTMLHeader($header);
            $pdf->AddPageByArray(['margin-top' => 28, 'margin-bottom' => 24]);
        } else {
            // Without a cover the first page opens with the letterhead; the running header starts on page 2.
            $pdf->AddPageByArray(['margin-top' => 14, 'margin-bottom' => 24]);
            $pdf->SetHTMLHeader($header);
            $logo = $this->image(Settings::logo_path('logo'), 'height:' . (float) $this->s['logo_mm'] . 'mm;max-width:80mm');
            $pdf->WriteHTML('<table class="party"><tr><td>' . $logo . '</td><td class="r" style="width:55%">' . $this->company() . '</td></tr></table><div class="rule" style="margin:4mm 0 6mm">&nbsp;</div>' . $this->title('left') . '<div style="height:3mm"></div>' . $this->meta());
            $pdf->tMargin = $pdf->orig_tMargin = 28;
        }
        $n = 0;
        $section = static function (string $title, string $body) use (&$n): string {
            return $body === '' ? '' : '<h2><span>' . (++$n) . '.</span> ' . $title . '</h2>' . $body;
        };
        $html = $section('Εισαγωγή', $this->rich($o['intro'])) . $section('Προϊόντα και τιμές', $this->items($t))
            . $section('Τρόπος πληρωμής', $this->rich($o['payment']) . ($o['show_banks'] ? $this->banks() : '')) . $section('Όροι προσφοράς', $this->rich($o['terms']));
        if ($sig = $this->image(Settings::logo_path('signature'), 'max-width:60mm;max-height:38mm')) {
            $html .= '<div style="text-align:right;margin-top:8mm;page-break-inside:avoid">' . $sig . '</div>';
        }
        $pdf->WriteHTML($html ?: '<p></p>');
        return $pdf->Output('', 'S');
    }
}
