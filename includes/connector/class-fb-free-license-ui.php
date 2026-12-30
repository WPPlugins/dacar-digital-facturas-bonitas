<?php
namespace DacarDigital\FacturasBonitas;
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/class-fb-onboarding-store.php';
final class FB_Free_License_UI
{
    private static $registered = false;
    private const FLOW = 'dacar_fb_onboarding_v1_';
    public static function register(): void
    {
        if (self::$registered) { return; }
        self::$registered = true;
        add_action('admin_post_fb_free_license_prepare', [self::class, 'prepare']);
        add_action('admin_post_fb_free_license_return', [self::class, 'complete']);
        add_action('admin_post_nopriv_fb_free_license_return', [self::class, 'anonymous_return']);
        add_action('admin_init', [FB_Onboarding_Store::class, 'cleanup']);
        add_action('rest_api_init', [self::class, 'register_routes']);
    }
    public static function register_routes(): void
    {
        register_rest_route('facturas-bonitas/v1', '/cloud-proof', [
            'methods' => 'POST', 'permission_callback' => '__return_true',
            'callback' => static function ($request) {
                $proof = $request->get_param('proof');
                $result = is_string($proof) ? FB_Cloud_Proof::consume($proof) : [];
                $response = new \WP_REST_Response(!empty($result['ok']) ? $result['proof'] : ['error' => 'proof_denied'], !empty($result['ok']) ? 200 : 403);
                $response->header('Cache-Control', 'no-store');
                return $response;
            },
        ]);
    }
    public static function form(): void
    {
        if (!current_user_can('manage_options')) { return; }
        echo '<section><h3>' . esc_html__('Conectar Bonitas gratis', 'dacar-digital-facturas-bonitas') . '</h3>';
        echo '<p>' . esc_html__('Continúa en DACAR Digital para crear tu cuenta o acceder. Al confirmar tu correo se conectará Bonitas y volverás a esta tienda automáticamente.', 'dacar-digital-facturas-bonitas') . '</p>';
        echo '<p>' . esc_html_x('Registration is free and requires no purchase or payment details. Local Free features remain available without an account.', 'plugin interface', 'dacar-digital-facturas-bonitas') . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="fb_free_license_prepare">';
        wp_nonce_field(FB_Cloud_Proof::NONCE);
        echo '<label><input type="checkbox" name="consent" value="1" required> ' . esc_html__('Autorizo a enviar a DACAR Digital la dirección e identificadores técnicos de esta tienda para conectarla. Esta solicitud no envía pedidos ni datos de clientes.', 'dacar-digital-facturas-bonitas') . '</label>';
        echo '<p>' . esc_html_x('After connecting, the cloud service processes the design assets and document data needed for the features you use. You can review the terms and privacy policy in your DACAR Digital account.', 'plugin interface', 'dacar-digital-facturas-bonitas') . '</p>';
        echo '<details><summary>' . esc_html__('Recuperar una conexión o cambiar de dominio', 'dacar-digital-facturas-bonitas') . '</summary><p>';
        echo '<select name="operation"><option value="create">' . esc_html__('Nueva conexión', 'dacar-digital-facturas-bonitas') . '</option><option value="recover">' . esc_html__('Recuperar conexión', 'dacar-digital-facturas-bonitas') . '</option><option value="migrate">' . esc_html__('Cambiar dominio', 'dacar-digital-facturas-bonitas') . '</option></select> ';
        echo '<input name="store_ref" placeholder="' . esc_attr__('Referencia de tienda (solo recuperación)', 'dacar-digital-facturas-bonitas') . '"></p></details>';
        submit_button(__('Continuar en DACAR Digital', 'dacar-digital-facturas-bonitas'));
        echo '</form></section>';
    }
    public static function portal_url(): string
    {
        return \Dacar\Connector\DestinationPolicy::onboardingPortalUrl();
    }
    public static function begin(string $nonce, bool $consent, string $operation, string $storeRef): array
    {
        if (self::portal_url() === '' || FB_Connection_Credentials_Store::has_credentials()) {
            return ['ok' => false, 'error_code' => 'fb_connection_already_configured'];
        }
        $prepared = FB_Cloud_Proof::prepare($nonce, $consent, $operation, $storeRef);
        if (empty($prepared['ok'])) { return $prepared; }
        $proof = $prepared['proof'];
        $state = bin2hex(random_bytes(32));
        $flow = array_intersect_key($proof, array_flip(['operation','store_ref','origin','installation_id','site_id','environment','consent_version']));
        $flow['actor'] = get_current_user_id();
        $flow['expires'] = time() + DAY_IN_SECONDS;
        $flow['status'] = 'pending';
        $flow['request_id'] = $proof['request_id'];
        if (!FB_Onboarding_Store::save($state, $flow)) {
            return ['ok' => false, 'error_code' => 'fb_connection_unavailable'];
        }
        // The initial five-minute proof is never sent. A fresh proof is prepared
        // only after the user has registered/logged in and authorized the store.
        $start = array_intersect_key($flow, array_flip(['operation','store_ref','origin','installation_id','site_id','environment','consent_version']));
        $start['state'] = $state;
        $start['continuation_version'] = '2';
        $start['operation_expires'] = (string) $flow['expires'];
        $start['return_url'] = admin_url('admin-post.php?action=fb_free_license_return');
        return ['ok' => true, 'start' => $start];
    }
    public static function prepare(): void
    {
        $nonce = self::request_string($_POST['_wpnonce'] ?? null);
        $consent = self::request_string($_POST['consent'] ?? null);
        $operation = self::request_string($_POST['operation'] ?? null);
        $store_ref = self::request_string($_POST['store_ref'] ?? '');
        if ($nonce === null || $consent !== '1' || $operation === null || $store_ref === null) {
            self::fail();
        }
        $result = self::begin($nonce, true, $operation, trim($store_ref));
        if (empty($result['ok'])) { self::fail(); }
        self::document_start('Continuando en DACAR Digital…', self::portal_url());
        echo '<form id="fb-connect" method="post" action="' . esc_url(self::portal_url()) . '"><input type="hidden" name="bonitas_start" value="' . esc_attr(wp_json_encode($result['start'])) . '"><noscript><button type="submit">Continuar</button></noscript></form>';
        ?>
        <script nonce="<?php echo esc_attr(self::$scriptNonce); ?>">
        document.getElementById("fb-connect").submit();
        </script>
        <?php
        echo '</body></html>'; exit;
    }
    private static function reconciled(array $flow): bool
    {
        $target = $flow['target'] ?? null;
        if (!is_array($target)) { return false; }
        $credentials = FB_Connection_Credentials_Store::credentials();
        foreach (['license_id','site_id','installation_id','environment'] as $field) {
            if (!is_string($target[$field] ?? null) || ($credentials[$field] ?? null) !== $target[$field]) { return false; }
        }
        if (($target['origin'] ?? '') !== $flow['origin'] || $target['installation_id'] !== $flow['installation_id']
            || $target['environment'] !== $flow['environment'] || ($credentials['domain'] ?? '') !== FB_Connection_Credentials_Store::current_domain()
            || $flow['origin'] !== home_url('/')) { return false; }
        $ent = FB_Entitlement_Store::cached(); // Verifies signature and current canonical binding.
        $observed = static function (array $value): bool {
            return ($value['effective']['source'] ?? '') === 'free_visual_license_v1'
                && ($value['entitlement_version'] ?? '') === 'fb-free-visual-v2'
                && FB_Entitlement_Provider::valid_render_consumption($value['render']['consumption'] ?? null);
        };
        // Activation can precede the first balance observation. Read it through
        // the signed lifecycle; never infer a grant or reset an existing balance.
        if (!$observed($ent)) {
            $refreshed = FB_Cerebro_Client::fetch_entitlement(true);
            if (empty($refreshed['ok'])) { return false; }
            $ent = FB_Entitlement_Store::cached();
        }
        return $observed($ent);
    }
    public static function finish(string $state, string $ticket, string $nonce): array
    {
        if (!current_user_can('manage_options') || !wp_verify_nonce($nonce, 'fb_free_license_return')
            || preg_match('/^[a-f0-9]{64}$/D', $state) !== 1 || preg_match('/^[a-f0-9]{64}$/D', $ticket) !== 1) {
            return ['ok' => false, 'error_code' => 'fb_connection_return_denied'];
        }
        global $wpdb;
        $lock = 'fb_link_' . substr(hash('sha256', $wpdb->prefix . $state), 0, 48);
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)', $lock)) !== '1') { return ['ok' => false, 'error_code' => 'fb_connection_busy']; }
        try {
            $flow = FB_Onboarding_Store::read($state);
            // Version one remains a manual legacy operation; never promote it to v2 authority.
            $legacy = $flow === null;
            if ($legacy) { $flow = get_transient(self::FLOW . hash('sha256', $state)); }
            if (!is_array($flow) || ($flow['actor'] ?? 0) !== get_current_user_id() || ($flow['expires'] ?? 0) <= time()) { return ['ok' => false, 'error_code' => 'fb_connection_expired']; }
            $save = static function (array $value) use ($state, $legacy): bool {
                return $legacy ? set_transient(self::FLOW . hash('sha256', $state), $value, max(1, $value['expires'] - time())) : FB_Onboarding_Store::save($state, $value);
            };
            $ticketHash = hash('sha256', $ticket);
            if (isset($flow['ticket_hash']) && hash_equals($flow['ticket_hash'], $ticketHash) && FB_Connection_Credentials_Store::has_credentials()) {
                if (!self::reconciled($flow)) { return ['ok' => false, 'error_code' => 'fb_connection_not_verified']; }
                $flow['status'] = 'completed'; unset($flow['link'], $flow['activation_sealed']);
                return ['ok' => $save($flow), 'consumption' => FB_Entitlement_Provider::render_consumption()];
            }
            $identity = FB_Connection_Credentials_Store::ensure_local_identity();
            if (isset($flow['target']) && (FB_Connection_Credentials_Store::has_credentials() || $identity['site_id'] !== $flow['site_id'])) {
                $receipt = self::portal_receipt($state, $ticket);
                if (!is_array($receipt) || ($receipt['target'] ?? null) !== $flow['target']) { return ['ok' => false, 'error_code' => 'fb_connection_return_denied']; }
                $flow['ticket_hash'] = $ticketHash;
                if (self::reconciled($flow)) {
                    $flow['status'] = 'completed'; unset($flow['link'], $flow['activation_sealed']);
                    return ['ok' => $save($flow), 'consumption' => FB_Entitlement_Provider::render_consumption()];
                }
                if (FB_Connection_Credentials_Store::has_credentials()) {
                    return ['ok' => false, 'error_code' => 'fb_connection_not_verified'];
                }
                // A process can die immediately after the verified canonical ID
                // was saved, before credentials. Only this committed target may
                // restore the original proof identity to recover the same grant.
                if (!FB_Connection_Credentials_Store::has_credentials() && $identity['site_id'] === $flow['target']['site_id']
                    && $identity['installation_id'] === $flow['installation_id']) {
                    $original = ['installation_id' => $flow['installation_id'], 'site_id' => $flow['site_id']];
                    if (!update_option(FB_Connection_Credentials_Store::OPTION_LOCAL_IDENTITY, $original, false)
                        && get_option(FB_Connection_Credentials_Store::OPTION_LOCAL_IDENTITY) !== $original) { return ['ok' => false, 'error_code' => 'fb_connection_unavailable']; }
                }
            }
            if (isset($flow['ticket_hash'], $flow['activation_sealed']) && hash_equals($flow['ticket_hash'], $ticketHash)
                && ($flow['activation_expires'] ?? 0) > time() && !FB_Connection_Credentials_Store::has_credentials()) {
                $saved = FB_Onboarding_Store::open($flow['activation_sealed']);
                if ($saved && isset($saved['token'])) {
                    $retry = FB_Cerebro_Client::activate($saved['token']);
                    if (!empty($retry['ok']) && self::reconciled($flow)) {
                        $flow['status'] = 'completed'; unset($flow['link'], $flow['activation_sealed']);
                        return ['ok' => $save($flow), 'consumption' => FB_Entitlement_Provider::render_consumption()];
                    }
                    if (empty($retry['ok'])) { return $retry; }
                    return ['ok' => false, 'error_code' => 'fb_connection_not_verified'];
                }
            }
            $identity = FB_Connection_Credentials_Store::ensure_local_identity();
            if ($identity['installation_id'] !== $flow['installation_id'] || $identity['site_id'] !== $flow['site_id']
                || FB_Connection_Credentials_Store::has_credentials()) {
                return ['ok' => false, 'error_code' => 'fb_connection_identity_changed'];
            }
            $existing = $flow['link'] ?? null;
            if ($existing === null || empty(FB_Cloud_Proof::consume($existing['proof'])['ok'])) {
                $p = FB_Cloud_Proof::prepare(wp_create_nonce(FB_Cloud_Proof::NONCE), true, $flow['operation'], $flow['store_ref'], $flow['request_id'] ?? $existing['request_id'] ?? null);
                if (empty($p['ok'])) { return $p; }
                $link = array_intersect_key($p['proof'], array_flip(['request_id','operation','store_ref','origin','installation_id','site_id','environment','consent_version','proof']));
                foreach (['origin','installation_id','site_id','environment','consent_version'] as $field) {
                    if ($link[$field] !== $flow[$field]) { return ['ok' => false, 'error_code' => 'fb_connection_identity_changed']; }
                }
                $flow['link'] = $link; $flow['request_id'] = $link['request_id'];
                if (!$save($flow)) { return ['ok' => false, 'error_code' => 'fb_connection_unavailable']; }
            }
            $portal = self::portal_url();
            if ($portal === '') { return ['ok' => false, 'error_code' => 'fb_connection_destination_invalid']; }
            $args = ['timeout' => 20, 'redirection' => 0, 'limit_response_size' => 131072, 'headers' => ['Content-Type' => 'application/json'],
                'body' => wp_json_encode(['ticket' => $ticket, 'state' => $state, 'link' => $flow['link']])];
            $response = \Dacar\Connector\DestinationPolicy::postOnboardingExchange($portal, $args);
            if (is_wp_error($response)) { return ['ok' => false, 'error_code' => 'fb_connection_transport_failed']; }
            $data = json_decode(wp_remote_retrieve_body($response), true);
            if (wp_remote_retrieve_response_code($response) !== 200 || !is_array($data) || ($data['ok'] ?? false) !== true || !is_string($data['activation_token'] ?? null)) {
                return ['ok' => false, 'error_code' => ($data['error'] ?? '') === 'connection_restart_required' ? 'fb_connection_restart_required' : 'fb_connection_exchange_failed'];
            }
            if (!$legacy && (!is_array($data['target'] ?? null) || ($data['target']['installation_id'] ?? '') !== $flow['installation_id']
                || ($data['target']['origin'] ?? '') !== $flow['origin'] || ($data['target']['environment'] ?? '') !== $flow['environment'])) {
                return ['ok' => false, 'error_code' => 'fb_connection_exchange_failed'];
            }
            $flow['target'] = $data['target'] ?? []; $flow['ticket_hash'] = $ticketHash; $flow['status'] = 'activating';
            $flow['activation_sealed'] = FB_Onboarding_Store::seal(['token' => $data['activation_token']]);
            $flow['activation_expires'] = min($flow['expires'], (int) ($data['activation_expires'] ?? (time() + 480)));
            // Commit the expected binding BEFORE activation can write credentials.
            if (!$save($flow)) { return ['ok' => false, 'error_code' => 'fb_connection_unavailable']; }
            $activated = FB_Cerebro_Client::activate($data['activation_token']); unset($data);
            if (empty($activated['ok'])) { return $activated; }
            if ($legacy) {
                $credentials = FB_Connection_Credentials_Store::credentials();
                $flow['target'] = array_intersect_key($credentials, array_flip(['license_id','site_id','installation_id','environment'])) + ['origin' => $flow['origin']];
            }
            if (!self::reconciled($flow)) { return ['ok' => false, 'error_code' => 'fb_connection_not_verified']; }
            $flow['status'] = 'completed'; unset($flow['link'], $flow['activation_sealed']);
            return ['ok' => $save($flow), 'consumption' => FB_Entitlement_Provider::render_consumption()];
        } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
    }
    private static function portal_receipt(string $state, string $ticket): ?array
    {
        $portal = self::portal_url();
        if ($portal !== 'https://dacardigital.com/bonitas-gratis/') { return null; }
        $r = wp_safe_remote_post($portal . 'wp-json/dacar-bonitas/v1/exchange', ['timeout' => 20, 'redirection' => 0, 'limit_response_size' => 8192,
            'headers' => ['Content-Type' => 'application/json'], 'body' => wp_json_encode(['state' => $state, 'ticket' => $ticket, 'receipt' => true])]);
        if (is_wp_error($r) || wp_remote_retrieve_response_code($r) !== 200) { return null; }
        $data = json_decode(wp_remote_retrieve_body($r), true);
        return is_array($data) && ($data['ok'] ?? false) === true ? $data : null;
    }
    /** Anonymous handoff stores no WordPress login and performs no activation. */
    public static function anonymous_return(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $id = self::capture_id($_POST['capture_id'] ?? null);
            $csrf = self::request_string($_POST['capture_csrf'] ?? null);
            $state = self::request_string($_POST['state'] ?? null);
            $ticket = self::request_string($_POST['ticket'] ?? null);
            if ($id === null || $csrf === null || $state === null || $ticket === null) {
                self::fail();
            }
            $seed = self::capture_seed($id);
            if ($seed === null || !hash_equals(hash_hmac('sha256', 'capture|' . $id, $seed), $csrf)
                || !preg_match('/^[a-f0-9]{64}$/D', $ticket)) {
                self::fail();
            }
            $flow = FB_Onboarding_Store::read($state);
            if (!$flow || ($flow['expires'] ?? 0) <= time()) { self::fail(); }
            $sealed = FB_Onboarding_Store::seal(['state' => $state, 'ticket' => $ticket]);
            $record = ['sealed' => $sealed, 'browser_hash' => hash('sha256', $seed), 'expires' => min($flow['expires'], time() + 1200)];
            // Key shares cleanup namespace; secret cookie and payload are separate.
            if (!FB_Onboarding_Store::save(hash('sha256', 'resume|' . $id), $record)) { self::fail(); }
            $return = add_query_arg('resume', $id, admin_url('admin-post.php?action=fb_free_license_return'));
            wp_safe_redirect(wp_login_url($return), 303); exit;
        }
        if (isset($_GET['resume'])) {
            $id = self::capture_id($_GET['resume']);
            if ($id === null) { self::fail(); }
            wp_safe_redirect(wp_login_url(add_query_arg('resume', $id, admin_url('admin-post.php?action=fb_free_license_return'))), 303); exit;
        }
        $id = bin2hex(random_bytes(16)); $seed = bin2hex(random_bytes(32));
        setcookie('fb_capture_' . $id, $seed, ['expires' => time() + 1200, 'path' => wp_parse_url(admin_url(), PHP_URL_PATH), 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
        self::document_start('Accede a tu tienda para completar la conexión');
        echo '<form id="fb-return" method="post"><input type="hidden" name="capture_id" value="' . esc_attr($id) . '"><input type="hidden" name="capture_csrf" value="' . esc_attr(hash_hmac('sha256', 'capture|' . $id, $seed)) . '"><input type="hidden" name="state"><input type="hidden" name="ticket"></form>';
        self::fragment_script(); echo '</body></html>'; exit;
    }
    private static function fragment_script(): void
    {
        ?>
        <script nonce="<?php echo esc_attr(self::$scriptNonce); ?>">
        const params = new URLSearchParams(location.hash.slice(1));
        history.replaceState(null, "", location.pathname + location.search);
        const state = params.get("state") || "";
        const ticket = params.get("ticket") || "";
        if (/^[a-f0-9]{64}$/.test(state) && /^[a-f0-9]{64}$/.test(ticket)) {
            const form = document.getElementById("fb-return");
            form.elements.state.value = state;
            form.elements.ticket.value = ticket;
            form.submit();
        } else {
            document.querySelector("h1").textContent = "Vuelve al plugin para iniciar la conexión.";
        }
        </script>
        <?php
    }
    public static function complete(): void
    {
        if (!current_user_can('manage_options')) { self::fail(); }
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $state = self::request_string($_POST['state'] ?? null) ?? '';
            $ticket = self::request_string($_POST['ticket'] ?? null) ?? '';
            $nonce = self::request_string($_POST['_wpnonce'] ?? null) ?? '';
            $result = self::finish($state, $ticket, $nonce);
            if (!empty($result['ok'])) {
                wp_safe_redirect(admin_url('admin.php?page=facturas-bonitas&tab=bonitas&dacar_fb_license_status=license_connected')); exit;
            }
            self::document_start('No se pudo completar la conexión');
            $resume = !in_array($result['error_code'] ?? '', ['fb_connection_expired','fb_connection_return_denied',
                'fb_connection_identity_changed','fb_connection_restart_required','fb_connection_destination_invalid'], true);
            echo $resume ? '<p>No se ha completado la conexión. Puedes reintentarlo.</p>'
                : '<p>Vuelve al plugin e inicia la conexión de nuevo para autorizar esta tienda.</p>';
            if ($resume && preg_match('/^[a-f0-9]{64}$/D', $state) === 1 && preg_match('/^[a-f0-9]{64}$/D', $ticket) === 1) {
                echo '<form method="post">'; wp_nonce_field('fb_free_license_return');
                echo '<input type="hidden" name="state" value="' . esc_attr($state) . '">';
                echo '<input type="hidden" name="ticket" value="' . esc_attr($ticket) . '">';
                echo '<button type="submit">Reintentar</button></form>';
            }
            echo '<p><a href="' . esc_url(admin_url('admin.php?page=facturas-bonitas&tab=licencia')) . '">Volver al plugin</a></p></body></html>'; exit;
        }
        if (isset($_GET['resume'])) {
            $id = self::capture_id($_GET['resume']);
            if ($id === null) { self::fail(); }
            $seed = self::capture_seed($id);
            if ($seed === null) { self::fail(); }
            $record = FB_Onboarding_Store::read(hash('sha256', 'resume|' . $id));
            if (!$record || ($record['expires'] ?? 0) <= time() || !hash_equals($record['browser_hash'], hash('sha256', $seed))) { self::fail(); }
            $handoff = FB_Onboarding_Store::open($record['sealed']);
            if (!$handoff) { self::fail(); }
            self::document_start('Completando la conexión…');
            echo '<form id="fb-return" method="post">'; wp_nonce_field('fb_free_license_return');
            foreach (['state','ticket'] as $field) { echo '<input type="hidden" name="' . esc_attr($field) . '" value="' . esc_attr($handoff[$field]) . '">'; }
            echo '<noscript><button type="submit">Continuar</button></noscript></form>';
            ?>
            <script nonce="<?php echo esc_attr(self::$scriptNonce); ?>">
            document.getElementById("fb-return").submit();
            </script>
            <?php
            echo '</body></html>'; exit;
        }
        self::document_start('Completando la conexión…');
        echo '<form id="fb-return" method="post">'; wp_nonce_field('fb_free_license_return');
        echo '<input type="hidden" name="state"><input type="hidden" name="ticket"></form>';
        self::fragment_script();
        echo '</body></html>'; exit;
    }
    private static function request_string($value): ?string
    {
        return is_string($value) ? wp_unslash($value) : null;
    }

    private static function capture_id($value): ?string
    {
        $id = self::request_string($value);
        return $id !== null && preg_match('/^[a-f0-9]{32}$/D', $id) === 1 ? $id : null;
    }

    private static function capture_seed(string $id): ?string
    {
        $seed = self::request_string($_COOKIE['fb_capture_' . $id] ?? null);
        return $seed !== null && preg_match('/^[a-f0-9]{64}$/D', $seed) === 1 ? $seed : null;
    }

    private static $scriptNonce = '';
    private static function document_start(string $title, string $formAction = "'self'"): void
    {
        self::$scriptNonce = base64_encode(random_bytes(18));
        nocache_headers(); header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; script-src 'nonce-" . self::$scriptNonce . "'; form-action " . $formAction . "; base-uri 'none'; frame-ancestors 'none'");
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html($title) . '</title></head><body><h1>' . esc_html($title) . '</h1>';
    }
    private static function fail(): void { wp_die(esc_html__('No se pudo autorizar la conexión. Vuelve al plugin e inténtalo de nuevo.', 'dacar-digital-facturas-bonitas'), '', ['response' => 403]); }
}
