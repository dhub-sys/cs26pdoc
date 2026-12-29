<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Router of the standalone app. */
final class App
{
    const MESSAGES = [
        'bad' => 'Τα στοιχεία δεν είναι σωστά ή ο λογαριασμός δεν έχει πρόσβαση.',
        'human' => 'Ο έλεγχος ασφαλείας δεν ολοκληρώθηκε. Δοκίμασε ξανά.',
        'locked' => 'Έγιναν πολλές προσπάθειες. Δοκίμασε ξανά σε λίγη ώρα.',
        'setup' => 'Η σύνδεση δεν έχει ενεργοποιηθεί ακόμη: λείπουν τα κλειδιά Turnstile (wp-admin → Co.In).',
        'expired' => 'Η διαδικασία σύνδεσης έληξε. Συνδέσου ξανά.',
        'code' => 'Ο κωδικός δεν είναι σωστός.',
        'code_expired' => 'Ο κωδικός δεν ισχύει πλέον. Ζήτησε νέο κωδικό.',
        'wait' => 'Περίμενε λίγο πριν ζητήσεις νέο κωδικό.',
        'mail' => 'Το email με τον κωδικό δεν στάλθηκε. Έλεγξε τις ρυθμίσεις email του site.',
        'ip' => 'Ο λογαριασμός σου δεν συνδέεται από αυτή τη διεύθυνση IP. Μίλησε με τον διαχειριστή.',
        'new' => 'Στείλαμε νέο κωδικό στο email σου.',
    ];

    private static function base(): string { return untrailingslashit((string) get_option('home')); }

    public static function url(array $args = []): string
    {
        $url = get_option('permalink_structure') ? self::base() . '/' . Settings::access()['slug'] . '/' : self::base() . '/?woo_offers=1';
        $url = is_ssl() ? set_url_scheme($url, 'https') : $url;
        return $args ? add_query_arg(array_map('rawurlencode', array_map('strval', $args)), $url) : $url;
    }

    public static function is_request(): bool
    {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) {
            return false;
        }
        if (!get_option('permalink_structure')) {
            return isset($_GET['woo_offers']);
        }
        $path = trim(rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH)), '/');
        $home = trim((string) parse_url(self::base(), PHP_URL_PATH), '/');
        return $path !== '' && $path === trim($home . '/' . Settings::access()['slug'], '/');
    }

    /** The site is served over https. */
    public static function https(): bool { return wp_parse_url(self::base(), PHP_URL_SCHEME) === 'https'; }

    /** A server behind a proxy may not know that the visitor came by https; the mark in the address stops an endless loop. */
    private static function force_https(): void
    {
        if (!self::https() || is_ssl() || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https' || isset($_GET['wo_https']) || ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            return;
        }
        wp_safe_redirect(set_url_scheme(self::url(array_map('strval', array_filter(array_diff_key(wp_unslash($_GET), ['woo_offers' => 1]), 'is_scalar')) + ['wo_https' => 1]), 'https'), 302);
        exit;
    }

    private static string $nonce = '';

    /** Attribute that lets a script of the page run. */
    public static function nonce(): string { return ' nonce="' . self::$nonce . '"'; }

    /** Only scripts of the plugin and of Turnstile run, whatever text ends up in a page. */
    private static function policy(): void
    {
        self::$nonce = bin2hex(random_bytes(16));
        $own = [];
        foreach ([plugins_url('', WOO_OFFERS_FILE), wp_get_upload_dir()['baseurl'], self::base()] as $u) { // The site may answer with and without www.
            $p = wp_parse_url($u);
            if (!empty($p['host'])) {
                $own[] = $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
            }
        }
        $own = "'self' " . implode(' ', array_unique($own));
        $csp = "default-src 'none'; script-src $own 'nonce-" . self::$nonce . "' https://challenges.cloudflare.com; style-src $own 'unsafe-inline'; font-src $own; img-src $own https: data: blob:; "
            . "connect-src $own; frame-src $own blob: https://challenges.cloudflare.com; object-src 'self' blob:; form-action $own; base-uri 'none'; frame-ancestors 'self'";
        $csp = (string) apply_filters('woo_offers_csp', $csp);
        if ($csp !== '') {
            header('Content-Security-Policy: ' . $csp);
        }
    }

    public static function can_configure(): bool { return current_user_can('manage_woocommerce'); }

    public static function param(string $k): string { return is_string($_GET[$k] ?? null) ? sanitize_text_field(wp_unslash($_GET[$k])) : ''; }

    public static function go(array $args = []): void
    {
        wp_safe_redirect(self::url($args), 303);
        exit;
    }

    public static function run(): void
    {
        if (!function_exists('WC')) {
            wp_die('Το Co.In χρειάζεται ενεργό το WooCommerce.');
        }
        Install::maybe();
        foreach (['DONOTCACHEPAGE', 'DONOTCACHEOBJECT', 'DONOTMINIFY'] as $c) {
            defined($c) || define($c, true);
        }
        self::force_https();
        nocache_headers();
        self::policy();
        header('X-Robots-Tag: noindex, nofollow');
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
        $action = self::param('a');
        if ($post && !self::same_origin()) {
            wp_die('Μη έγκυρο αίτημα.', '', 403);
        }
        // The app has its own sign-in: a WordPress login in the same browser gives no access.
        wp_set_current_user(0);
        $user = Auth::user();
        if (!IpAllow::allowed($user) && !($user && $post && $action === 'logout')) {
            self::denied($user);
        }
        if (!$user) {
            self::guest($post, $action);
        }
        wp_set_current_user($user->ID);
        if ($post) {
            self::post($action);
        }
        if ($action === 'pdf') {
            $o = Offer::find((int) self::param('id'));
            $o ? self::pdf($o, self::param('dl') === '1') : wp_die('Η προσφορά δεν βρέθηκε.', '', 404);
        }
        if ($action === 'package_pdf') {
            $p = Packages::find((int) self::param('id'));
            $p ? self::output(PackagePdf::report($p), PackagePdf::filename($p), self::param('dl') === '1') : wp_die('Το πακέτο δεν βρέθηκε.', '', 404);
        }
        if ($action === 'estimate_pdf') {
            $e = Estimates::find((int) self::param('id'));
            try {
                Estimates::ready($e);
            } catch (\RuntimeException $x) {
                wp_die(esc_html($x->getMessage()), '', $e ? 422 : 404);
            }
            self::output(EstimatePdf::report($e), EstimatePdf::filename($e), self::param('dl') === '1');
        }
        if ($action === 'contract_pdf') {
            $c = Contracts::find((int) self::param('id'));
            $m = Contracts::month(self::param('m'));
            $c ? self::output(ContractPdf::report($c, $m), ContractPdf::file($c, $m), self::param('dl') === '1') : wp_die('Το συμβόλαιο δεν βρέθηκε.', '', 404);
        }
        self::page($user);
    }

    private static function same_origin(): bool
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($origin === '') {
            return true; // Older clients; signed-in actions still need the token.
        }
        $host = parse_url($origin, PHP_URL_HOST);
        return $host && strcasecmp($host, (string) preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '')) === 0;
    }

    private static function denied(?\WP_User $user): void
    {
        if (isset($_SERVER['HTTP_X_WO_TOKEN'])) {
            self::json(['error' => 'Η εφαρμογή δεν ανοίγει από αυτή τη διεύθυνση IP (' . IpAllow::ip() . ').'], 403);
        }
        self::view('denied', ['user' => $user], 403);
        exit;
    }

    private static function guest(bool $post, string $action): void
    {
        if ($post) {
            $in = array_map(static fn($v) => is_string($v) ? $v : '', wp_unslash($_POST));
            switch ($action) {
                case 'login':
                    $m = Auth::login($in);
                    self::go($m ? ['m' => $m] : []);
                case 'verify':
                    $m = Auth::verify((string) preg_replace('/\D+/', '', $in['otp'] ?? ''));
                    self::go($m ? ['m' => $m] : []);
                case 'resend':
                    self::go(['m' => Auth::resend() ?: 'new']);
                case 'cancel':
                    Auth::cancel();
                    self::go();
            }
            self::json(['error' => 'Η σύνδεσή σου έληξε. Άνοιξε την εφαρμογή σε νέα καρτέλα, συνδέσου και μετά αποθήκευσε ξανά.'], 401);
        }
        if ($action !== '') {
            self::go();
        }
        $pending = Auth::pending();
        $code = self::param('m');
        self::view($pending ? 'otp' : 'login', ['pending' => $pending, 'message' => self::MESSAGES[$code] ?? '', 'good' => $code === 'new']);
        exit;
    }

    /** Form that this request saves: [action, input], for the log. */
    private static ?array $saving = null;

    public static function json(array $data, int $status = 200): void
    {
        if (self::$saving && $status < 400) {
            [$action, $in] = self::$saving;
            self::$saving = null;
            Log::saved($action, $in);
        }
        while (ob_get_level()) {
            ob_end_clean();
        }
        status_header($status);
        header('Content-Type: application/json; charset=utf-8');
        echo wp_json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private static function pdf(array $o, bool $download = false): void { self::output(Pdf::render($o), Pdf::filename($o), $download); }

    private static function output(string $bin, string $name, bool $download): void
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
        header_remove('Content-Security-Policy'); // It would also bind the PDF viewer of the browser.
        status_header(200);
        header('Content-Type: application/pdf');
        header('Content-Length: ' . strlen($bin));
        header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="document.pdf"; filename*=UTF-8\'\'' . rawurlencode($name));
        echo $bin;
        exit;
    }

    private static function post(string $action): void
    {
        $token = $_SERVER['HTTP_X_WO_TOKEN'] ?? ($_POST['token'] ?? '');
        if (!is_string($token) || !Auth::check_csrf($token)) {
            self::json(['error' => 'Η σελίδα έληξε. Ανανέωσέ την και δοκίμασε ξανά.'], 403);
        }
        if ($action === 'logout') {
            Auth::logout();
            self::go();
        }
        $in = strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === 0 ? json_decode((string) file_get_contents('php://input'), true) : [];
        $in = is_array($in) ? $in : [];
        self::$saving = isset(Log::SAVES[$action]) ? [$action, $in] : null;
        try {
            switch ($action) {
                case 'search':
                    self::json(Products::search(mb_substr(sanitize_text_field((string) ($in['q'] ?? '')), 0, 100), absint($in['cat'] ?? 0), absint($in['page'] ?? 1)));
                case 'variations':
                    self::json(['items' => Products::variations(absint($in['id'] ?? 0))]);
                case 'lines':
                    $ids = array_slice(array_unique(array_map('absint', (array) ($in['ids'] ?? []))), 0, 300);
                    self::json(['items' => array_values(array_filter(array_map([Products::class, 'line'], $ids))), 'incl' => Settings::shop_incl()]);
                case 'save':
                    $o = Clients::linked('offer', $in, static fn() => Offer::save(Offer::sanitize($in)));
                    self::json(['id' => $o['id'], 'number' => $o['number'], 'status' => $o['status']]);
                case 'preview':
                    self::pdf(Offer::sanitize($in));
                case 'duplicate':
                    self::json(['url' => self::url(['v' => 'offer', 'id' => Clients::linked('offer', $in, static fn() => Offer::duplicate(absint($in['id'] ?? 0)))['id']])]);
                case 'delete':
                    Offer::delete(absint($in['id'] ?? 0));
                    self::json(['url' => self::url(['v' => 'offers'])]);
                case 'send':
                    self::send($in);
                case 'plan_save':
                    self::json(['url' => self::url(['v' => 'plan', 'id' => Plans::save(Plans::sanitize($in))])]);
                case 'plan_delete':
                    Plans::delete(absint($in['id'] ?? 0));
                    self::json(['url' => self::url(['v' => 'plans'])]);
                case 'package_save':
                    self::json(['url' => self::url(['v' => 'package', 'id' => Clients::linked('package', $in, static fn() => Packages::save(Packages::sanitize($in)))])]);
                case 'package_delete':
                    Packages::delete(absint($in['id'] ?? 0));
                    self::json(['url' => self::url(['v' => 'packages'])]);
                case 'package_send':
                    $p = Packages::find(absint($in['id'] ?? 0));
                    if (!$p) {
                        throw new \RuntimeException('Το πακέτο δεν βρέθηκε.');
                    }
                    self::mail_pdf($in, 'Πακέτο ' . $p['number'], 'Paketo-' . (trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', $p['number']), '-') ?: $p['id']), static fn() => PackagePdf::report($p), 'package');
                    Packages::mark_sent($p['id']);
                    self::json(['ok' => true]);
                case 'estimate_save':
                    self::json(['url' => self::url(['v' => 'estimate', 'id' => Clients::linked('estimate', $in, static fn() => Estimates::save(Estimates::sanitize($in)))])]);
                case 'estimate_delete':
                    Estimates::delete(absint($in['id'] ?? 0));
                    self::json(['url' => self::url(['v' => 'estimates'])]);
                case 'estimate_send':
                    $e = Estimates::ready(Estimates::find(absint($in['id'] ?? 0)));
                    self::mail_pdf($in, 'Εκτίμηση ' . $e['number'], 'Ektimisi-' . (trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', $e['number']), '-') ?: $e['id']), static fn() => EstimatePdf::report($e), 'estimate');
                    Estimates::mark_sent($e['id']);
                    self::json(['ok' => true]);
                case 'contract_save':
                    self::json(['url' => self::url(['v' => 'contract', 'id' => Clients::linked('contract', $in, static fn() => Contracts::save(Contracts::sanitize($in))), 'm' => Contracts::month($in['month'] ?? '')])]);
                case 'contract_delete':
                    Contracts::delete(absint($in['id'] ?? 0));
                    self::json(['url' => self::url(['v' => 'contracts'])]);
                case 'contract_report':
                    Contracts::save_report($in);
                    self::json(['ok' => true]);
                case 'contract_routine':
                    self::month(Contracts::add_routine($in), $in);
                case 'work_save':
                    self::month(Contracts::save_work($in), $in);
                case 'work_done':
                    self::month(Contracts::finish($in), $in);
                case 'work_delete':
                    self::month(Contracts::delete_work($in), $in);
                case 'contract_send':
                    $c = Contracts::find(absint($in['id'] ?? 0));
                    if (!$c) {
                        throw new \RuntimeException('Το συμβόλαιο δεν βρέθηκε.');
                    }
                    $m = Contracts::month($in['month'] ?? '');
                    if (!Contracts::summary(Contracts::works($c['id'], $m))['count']) {
                        throw new \RuntimeException('Δεν υπάρχουν ολοκληρωμένες εργασίες σε αυτόν τον μήνα.');
                    }
                    self::mail_pdf($in, 'Αναφορά συντήρησης ' . Contracts::month_name($m), 'Syntirisi-' . $m, static fn() => ContractPdf::report($c, $m), 'contract');
                    Contracts::mark_sent($c['id'], $m);
                    self::json(['ok' => true, 'sent' => 'Στάλθηκε ' . wp_date('d/m/Y')]);
                case 'entry_save':
                    self::work(Packages::save_entry($in));
                case 'entry_delete':
                    self::work(Packages::delete_entry(absint($in['package'] ?? 0), absint($in['id'] ?? 0)));
                case 'cover':
                case 'renew_preview':
                case 'settings':
                case 'upload':
                case 'remove_logo':
                    if (!self::can_configure()) {
                        self::json(['error' => 'Δεν έχεις δικαίωμα αλλαγής των ρυθμίσεων.'], 403);
                    }
                    if ($action === 'cover') {
                        Settings::preview($in);
                        self::output(Pdf::sample_cover(), 'cover.pdf', false);
                    }
                    if ($action === 'renew_preview') {
                        Settings::preview($in);
                        self::json(Services::sample((string) (is_string($in['state'] ?? null) ? $in['state'] : '')));
                    }
                    if ($action === 'settings') {
                        self::save_settings($in);
                        self::json(['ok' => true]);
                    }
                    if ($action === 'upload') {
                        self::json(['url' => Settings::upload(sanitize_key($_POST['kind'] ?? ''), (array) ($_FILES['file'] ?? []))]);
                    }
                    Settings::set_logo(sanitize_key((string) ($in['kind'] ?? '')), '');
                    self::json(['ok' => true]);
            }
            Desk::post($action, $in);
        } catch (\RuntimeException $e) {
            self::json(['error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            error_log('Woo Offers: ' . $e);
            self::json(['error' => 'Παρουσιάστηκε σφάλμα. Λεπτομέρειες υπάρχουν στο αρχείο σφαλμάτων του site.'], 500);
        }
        self::json(['error' => 'Άγνωστη ενέργεια.'], 400);
    }

    private static function save_settings(array $in): void
    {
        $old = Settings::all();
        $changes = Guard::changes($old, Settings::draft($in));
        $was = IpAllow::settings();
        $ips = $was;
        // Who may come in is decided by administrators, as in wp-admin.
        if (isset($in['ip_list']) && current_user_can('manage_options')) {
            $ips = IpAllow::clean(['list' => $in['ip_list'], 'scope' => $in['ip_scope'] ?? ''], true);
            $changes += Guard::ips($was, $ips);
        }
        if ($changes) {
            if (!is_string($in['password'] ?? null) || $in['password'] === '') {
                self::json(['error' => 'Χρειάζεται ο κωδικός πρόσβασής σου.', 'confirm' => array_keys($changes)], 422);
            }
            Auth::confirm($in['password']);
        }
        Settings::save($in);
        if ($ips !== $was) {
            update_option(IpAllow::OPTION, $ips);
        }
        $changes ? Guard::tell($changes) : Log::add('settings', 'Αποθήκευση ρυθμίσεων');
    }

    private static function send(array $in): void
    {
        $o = Offer::find(absint($in['id'] ?? 0));
        if (!$o) {
            throw new \RuntimeException('Η προσφορά δεν βρέθηκε.');
        }
        self::mail_pdf($in, 'Προσφορά ' . $o['number'], 'Prosfora-' . (preg_replace('/[^A-Za-z0-9._-]+/', '-', $o['number']) ?: $o['id']), static fn() => Pdf::render($o), 'offer');
        Offer::mark_sent($o['id']);
        self::json(['ok' => true]);
    }

    /** Sends a message with the document that $make returns as its attachment. */
    private static function mail_pdf(array $in, string $subject, string $name, callable $make, string $kind): void
    {
        $to = Mailer::addresses($in['to'] ?? '');
        Mailer::send($to, sanitize_text_field((string) ($in['subject'] ?? '')) ?: $subject, sanitize_textarea_field((string) ($in['body'] ?? '')), ['files' => [$name . '.pdf' => $make()], 'about' => ['kind' => $kind, 'doc' => absint($in['id'] ?? 0)]]);
    }

    /** The figures and the work list of a package, after a change. */
    private static function month(array $c, array $in): void
    {
        $works = Contracts::works($c['id'], Contracts::month($in['month'] ?? ''));
        ob_start();
        require WOO_OFFERS_DIR . 'templates/_month.php';
        self::json(['html' => (string) ob_get_clean()]);
    }

    private static function work(array $p): void
    {
        $entries = Packages::entries($p['id']);
        ob_start();
        require WOO_OFFERS_DIR . 'templates/_work.php';
        $html = (string) ob_get_clean();
        self::json(['html' => $html, 'count' => count($entries)]);
    }

    private static function page(\WP_User $user): void
    {
        // Links to the offers list from before the overview had filters only.
        $v = self::param('v') ?: (array_intersect_key($_GET, ['q' => 1, 'status' => 1, 'year' => 1]) ? 'offers' : 'overview');
        $data = ['user' => $user];
        Scheduler::plan();
        $desk = Desk::page($v, [self::class, 'param'], [self::class, 'go']);
        if ($desk !== null) {
            $data += $desk;
        } elseif ($v === 'offer') {
            $id = (int) self::param('id');
            $data['offer'] = $id ? Offer::find($id) : Offer::blank();
            if (!$data['offer']) {
                self::go(['v' => 'offers']);
            }
        } elseif ($v === 'overview') {
            $data['overview'] = Overview::data(self::param('year') === 'all' ? 0 : ((int) self::param('year') ?: (int) wp_date('Y')));
        } elseif ($v === 'help' || $v === 'changelog') {
            // Text only.
        } elseif ($v === 'package') {
            $id = (int) self::param('id');
            $p = $id ? Packages::find($id) : array_merge(Packages::blank(), ['plan_id' => (int) self::param('plan')]);
            if (!$p) {
                self::go(['v' => 'packages']);
            }
            $data['package'] = $p;
            $data['entries'] = $id ? Packages::entries($id) : [];
            // Plans that are switched off stay visible only where they are in use.
            $data['plans'] = array_filter(Plans::all(), static fn($x) => $x['active'] || $x['id'] === $p['plan_id']);
        } elseif ($v === 'contract') {
            $id = (int) self::param('id');
            $data['contract'] = $id ? Contracts::find($id) : Contracts::blank();
            if (!$data['contract']) {
                self::go(['v' => 'contracts']);
            }
            $data['month'] = Contracts::month(self::param('m'));
            $data['works'] = $id ? Contracts::works($id, $data['month']) : [];
            $data['report'] = Contracts::report($id, $data['month']);
        } elseif ($v === 'contracts') {
            $data['month'] = wp_date('Y-m');
            $data['last'] = Contracts::shift($data['month'], -1);
            $data['filter'] = ['q' => self::param('q'), 'status' => self::param('status'), 'page' => (int) self::param('p')];
            $data['list'] = Contracts::query($data['filter'], $data['month']);
            $data['unsent'] = Contracts::unsent($data['last']);
        } elseif ($v === 'estimate') {
            $id = (int) self::param('id');
            $data['plans'] = array_filter(Plans::all(), [Estimates::class, 'direct']);
            // Without a plan in the address, the first active one.
            $plan = Plans::find((int) self::param('plan')) ?: (array_values(array_filter($data['plans'], static fn($p) => $p['active']))[0] ?? null);
            $data['estimate'] = $id ? Estimates::find($id) : Estimates::blank($plan && Estimates::direct($plan) ? $plan : null);
            if (!$data['estimate']) {
                self::go(['v' => 'estimates']);
            }
        } elseif ($v === 'estimates') {
            $data['filter'] = ['q' => self::param('q'), 'status' => self::param('status'), 'page' => (int) self::param('p')];
            $data['list'] = Estimates::query($data['filter']);
        } elseif ($v === 'plan') {
            $id = (int) self::param('id');
            $data['plan'] = $id ? Plans::find($id) : Plans::blank();
            if (!$data['plan']) {
                self::go(['v' => 'plans']);
            }
        } elseif ($v === 'plans') {
            $data['plans'] = Plans::all();
            $data['open'] = Estimates::open();
        } elseif ($v === 'packages') {
            $data['filter'] = ['q' => self::param('q'), 'status' => self::param('status'), 'year' => (int) self::param('year'), 'page' => (int) self::param('p')];
            $data['list'] = Packages::query($data['filter']);
        } elseif ($v === 'settings' && self::can_configure()) {
            $data['settings'] = Settings::all();
        } else {
            $v = 'offers';
            $data['filter'] = ['q' => self::param('q'), 'status' => self::param('status'), 'year' => self::param('year') === 'all' ? 0 : ((int) self::param('year') ?: (int) wp_date('Y')), 'page' => (int) self::param('p')];
            $data['list'] = Offer::query($data['filter']);
        }
        foreach (['offer', 'package', 'estimate', 'contract'] as $k) {
            // From the card of a customer: the form opens with the details filled in.
            if ($v === $k && empty($data[$k]['id'])) {
                $c = Clients::find((int) self::param('client'));
                $data['client_id'] = $c ? $c['id'] : 0;
                $data[$k]['customer'] = $c ? array_intersect_key($c, array_flip(Clients::FIELDS)) : $data[$k]['customer'];
            }
        }
        $data['view'] = $v;
        self::view('shell', $data);
        exit;
    }

    public static function asset(string $file): string { return plugins_url('assets/' . $file, WOO_OFFERS_FILE) . '?v=' . VERSION; }

    public static function view(string $name, array $data = [], int $status = 200): void
    {
        status_header($status);
        header('Content-Type: text/html; charset=utf-8');
        extract($data, EXTR_SKIP);
        require WOO_OFFERS_DIR . 'templates/' . $name . '.php';
    }
}
