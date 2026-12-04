<?php
if (!defined('ABSPATH')) exit;
require_once __DIR__ . '/class-pmpro-fic-checkout-tax.php';

/** Dati fiscali del checkout: profilo riutilizzabile e copia immutabile per ordine. */
final class PMPro_FIC_Billing {
    const META = '_pmpro_fic_billing_snapshot';
    const PROFILE = '_pmpro_fic_billing_profile';
    const NONCE = 'pmpro_fic_billing_checkout';
    private $validated = null;
    private $pending = [];
    private $render_type = 'private';
    private $render_eu = false;
    private $tax;
    private $tax_rule = null;
    private $eu_quote = null;

    public function __construct() {
        $this->tax = new PMPro_FIC_Checkout_Tax();
        add_action('pmpro_checkout_after_user_fields', [$this, 'render']);
        add_filter('pmpro_checkout_checks', [$this, 'checkout_checks'], 30);
        add_filter('pmpro_registration_checks', [$this, 'checkout_checks'], 30); // Compatibilità PMPro precedente.
        add_filter('pmpro_checkout_order', [$this, 'attach_order'], 30);
        add_action('pmpro_added_order', [$this, 'save_order'], 5);
        add_action('pmpro_updated_order', [$this, 'save_order'], 5);
        add_action('pmpro_before_commit_express_checkout', [$this, 'before_paypal'], 5);
        add_action('pmpro_after_checkout', [$this, 'save_profile'], 30, 2);
        add_action('wp_enqueue_scripts', [$this, 'assets']);
    }

    public static function required($level = null): bool {
        if ($level === null) { global $pmpro_level; $level = $pmpro_level; }
        if (!is_object($level)) return false;
        foreach (['initial_payment', 'billing_amount', 'trial_amount'] as $field) {
            if (isset($level->$field) && is_numeric($level->$field) && (float) $level->$field > 0) return true;
        }
        return false;
    }

    private static function field(array $data, string $key): string {
        return isset($data[$key]) && is_string($data[$key]) ? trim(sanitize_text_field($data[$key])) : '';
    }

    /** Controlli di formato/checksum, non verifica dell'esistenza presso l'Agenzia delle Entrate. */
    public static function valid_numeric_tax_id(string $value): bool {
        if (!preg_match('/^[0-9]{11}$/D', $value) || $value === '00000000000') return false;
        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $digit = (int) $value[$i];
            if ($i % 2 === 1) { $digit *= 2; if ($digit > 9) $digit -= 9; }
            $sum += $digit;
        }
        return (10 - $sum % 10) % 10 === (int) $value[10];
    }

    public static function valid_tax_code(string $value): bool {
        if (preg_match('/^[0-9]{11}$/D', $value)) return self::valid_numeric_tax_id($value);
        if (!preg_match('/^[A-Z]{6}[0-9LMNPQRSTUV]{2}[ABCDEHLMPRST][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]$/D', $value)) return false;
        $odd = ['0'=>1,'1'=>0,'2'=>5,'3'=>7,'4'=>9,'5'=>13,'6'=>15,'7'=>17,'8'=>19,'9'=>21,
            'A'=>1,'B'=>0,'C'=>5,'D'=>7,'E'=>9,'F'=>13,'G'=>15,'H'=>17,'I'=>19,'J'=>21,'K'=>2,'L'=>4,'M'=>18,
            'N'=>20,'O'=>11,'P'=>3,'Q'=>6,'R'=>8,'S'=>12,'T'=>14,'U'=>16,'V'=>10,'W'=>22,'X'=>25,'Y'=>24,'Z'=>23];
        $sum = 0;
        for ($i = 0; $i < 15; $i++) $sum += $i % 2 === 0 ? $odd[$value[$i]] : (ctype_digit($value[$i]) ? (int) $value[$i] : ord($value[$i]) - 65);
        return chr(65 + $sum % 26) === $value[15];
    }

    public static function validate(array $input, bool $historical = false) {
        $data = [];
        foreach (['customer_type','first_name','last_name','company','email','street','zip','city','province','country','tax_code','vat_number','recipient_code','pec'] as $field) {
            $data[$field] = self::field($input, $field);
            if (strlen($data[$field]) > 200) return new WP_Error('billing_length', __('Un campo di fatturazione supera la lunghezza consentita.', 'fatture-in-cloud-sync'));
        }
        foreach (['province','country','tax_code','recipient_code'] as $field) $data[$field] = strtoupper($data[$field]);
        foreach (['tax_code','vat_number','recipient_code'] as $field) $data[$field] = preg_replace('/\s+/', '', $data[$field]);
        if (!in_array($data['customer_type'], ['private','business'], true)) return new WP_Error('billing_type', __('Scegli Privato oppure Azienda / professionista.', 'fatture-in-cloud-sync'));
        if ($data['country'] !== 'IT' && PMPro_FIC_VIES::is_eu($data['country']) && $data['customer_type'] === 'business'
            && ($historical || (PMPro_FIC_Checkout_Tax::enabled() && PMPro_FIC_VIES::enabled()))) {
            if (!is_email($data['email'])) return new WP_Error('billing_email', __('Inserisci un indirizzo email di fatturazione valido.', 'fatture-in-cloud-sync'));
            if ($data['company'] === '' || $data['street'] === '' || $data['city'] === '' || strlen($data['zip']) > 20 || strlen($data['province']) > 100) return new WP_Error('billing_address', __('Completa ragione sociale e indirizzo di fatturazione estero.', 'fatture-in-cloud-sync'));
            $vat = PMPro_FIC_VIES::vat($data['country'], $data['vat_number']);
            if (is_wp_error($vat)) return $vat;
            if (self::field($input, 'professional_use') !== '1') return new WP_Error('billing_professional', __('Conferma che acquisti il servizio per la tua attività professionale e che sei stabilito nel Paese di fatturazione indicato.', 'fatture-in-cloud-sync'));
            $data['professional_use'] = '1';
            $data['vat_number'] = $vat;
            $data['name'] = $data['company'];
            $data['first_name'] = $data['last_name'] = $data['tax_code'] = $data['pec'] = '';
            $data['recipient_code'] = 'XXXXXXX';
            return $data;
        }
        if ($data['country'] !== 'IT') {
            if (PMPro_FIC_Checkout_Tax::enabled()) return PMPro_FIC_Checkout_Tax::country_error($data['country'], $data['customer_type']);
            return new WP_Error('billing_country', __('Al momento gli acquisti sono disponibili con indirizzo di fatturazione in Italia.', 'fatture-in-cloud-sync'));
        }
        if (!is_email($data['email'])) return new WP_Error('billing_email', __('Inserisci un indirizzo email di fatturazione valido.', 'fatture-in-cloud-sync'));
        if ($data['street'] === '' || $data['city'] === '' || !preg_match('/^[0-9]{5}$/D', $data['zip'])
            || !preg_match('/^[A-Z]{2}$/D', $data['province']) || $data['province'] === 'EE') return new WP_Error('billing_address', __('Completa indirizzo, CAP italiano di 5 cifre, città e sigla della provincia.', 'fatture-in-cloud-sync'));
        if ($data['customer_type'] === 'private') {
            if ($data['first_name'] === '' || $data['last_name'] === '') return new WP_Error('billing_name', __('Inserisci nome e cognome per la fatturazione.', 'fatture-in-cloud-sync'));
            if (!self::valid_tax_code($data['tax_code'])) return new WP_Error('billing_tax_code', __('Inserisci un codice fiscale valido.', 'fatture-in-cloud-sync'));
            $data['company'] = $data['vat_number'] = $data['pec'] = '';
            $data['recipient_code'] = '0000000';
            $data['name'] = trim($data['first_name'] . ' ' . $data['last_name']);
        } else {
            if ($data['company'] === '') return new WP_Error('billing_company', __('Inserisci la ragione sociale o il nome del professionista.', 'fatture-in-cloud-sync'));
            if (!self::valid_numeric_tax_id($data['vat_number'])) return new WP_Error('billing_vat', __('Inserisci una partita IVA italiana valida di 11 cifre.', 'fatture-in-cloud-sync'));
            if ($data['tax_code'] !== '' && !self::valid_tax_code($data['tax_code'])) return new WP_Error('billing_tax_code', __('Il codice fiscale indicato non è valido.', 'fatture-in-cloud-sync'));
            if ($data['recipient_code'] !== '' && !preg_match('/^[A-Z0-9]{7}$/D', $data['recipient_code'])) return new WP_Error('billing_recipient', __('Il codice destinatario deve contenere 7 caratteri alfanumerici.', 'fatture-in-cloud-sync'));
            if ($data['pec'] !== '' && !is_email($data['pec'])) return new WP_Error('billing_pec', __('Inserisci un indirizzo PEC valido oppure lascia il campo vuoto.', 'fatture-in-cloud-sync'));
            $data['recipient_code'] = $data['recipient_code'] ?: '0000000';
            $data['first_name'] = $data['last_name'] = '';
            $data['name'] = $data['company'];
        }
        return $data;
    }

    public static function snapshot(int $order_id) {
        if (!function_exists('get_pmpro_membership_order_meta')) return [];
        $saved = get_pmpro_membership_order_meta($order_id, self::META, true);
        if ($saved === '' || $saved === null || $saved === false || $saved === []) return [];
        if (!is_array($saved) || ($saved['schema_version'] ?? 0) !== 1 || (int) ($saved['order_id'] ?? 0) !== $order_id || !is_array($saved['data'] ?? null)
            || (int) ($saved['user_id'] ?? 0) <= 0 || (int) ($saved['level_id'] ?? 0) <= 0
            || !is_string($saved['currency'] ?? null) || !preg_match('/^[A-Z]{3}$/D', $saved['currency'])) {
            return new WP_Error('billing_snapshot', 'La copia dei dati fiscali dell’ordine non è valida. Verifica l’ordine prima di creare il documento.');
        }
        $valid = self::validate($saved['data'], true);
        if (is_wp_error($valid)) return new WP_Error('billing_snapshot', 'La copia dei dati fiscali dell’ordine è incompleta o non valida.');
        $saved['data'] = $valid;
        if ($valid['country'] !== 'IT' && !isset($saved['tax'])) return new WP_Error('tax_snapshot', 'Manca la regola fiscale estera.');
        if (isset($saved['numeration']) && !in_array($saved['numeration'], ['/P','/R','/TEST'], true)) return new WP_Error('billing_snapshot', 'Sezionale della copia fiscale non valido.');
        if (($saved['numeration'] ?? '') === '/R' && ($saved['origin'] ?? '') !== 'renewal') return new WP_Error('billing_snapshot', 'Provenienza del sezionale rinnovi non valida.');
        $tax = PMPro_FIC_Checkout_Tax::validate_snapshot($saved);
        if (is_wp_error($tax)) return $tax;
        return $saved;
    }

    private function review_snapshot() {
        global $pmpro_review;
        if (!is_object($pmpro_review) || empty($pmpro_review->id)) return [];
        if ((int) $pmpro_review->user_id !== get_current_user_id() || get_current_user_id() <= 0) return new WP_Error('billing_owner', __('Accedi con l’account associato a questo checkout.', 'fatture-in-cloud-sync'));
        $saved = self::snapshot((int) $pmpro_review->id);
        if (is_wp_error($saved)) return $saved;
        if (!$saved || (int) $saved['user_id'] !== (int) $pmpro_review->user_id || (int) $saved['level_id'] !== (int) $pmpro_review->membership_id) {
            return new WP_Error('billing_missing', __('I dati di fatturazione di questo checkout non sono disponibili. Riparti dalla scelta del piano prima di pagare.', 'fatture-in-cloud-sync'));
        }
        return $saved;
    }

    public function checkout_checks($allowed) {
        $this->validated = null;
        $this->tax_rule = null;
        $this->tax->reset();
        if (!$allowed || !self::required()) return $allowed;
        if (!function_exists('add_pmpro_membership_order_meta') || !function_exists('get_pmpro_membership_order_meta')) {
            pmpro_setMessage(__('Aggiorna Paid Memberships Pro per salvare i dati di fatturazione.', 'fatture-in-cloud-sync'), 'pmpro_error');
            return false;
        }
        global $pmpro_review;
        if (is_object($pmpro_review) && !empty($pmpro_review->id)) {
            $saved = $this->review_snapshot();
            if (is_wp_error($saved)) { pmpro_setMessage($saved->get_error_message(), 'pmpro_error'); return false; }
            if (($saved['tax']['rule'] ?? '') === PMPro_FIC_VIES::RULE) {
                if (!PMPro_FIC_VIES::evidence_valid($saved['tax']['vies'], $saved['data'], PMPro_FIC_VIES::TTL)) {
                    pmpro_setMessage(__('La verifica VIES è scaduta. Riparti dal checkout prima di pagare.', 'fatture-in-cloud-sync'), 'pmpro_error'); return false;
                }
            }
            $this->validated = $saved['data'];
            $this->tax_rule = $saved['tax'] ?? null;
            return true;
        }
        $nonce = isset($_POST['fic_billing_nonce']) && is_string($_POST['fic_billing_nonce']) ? wp_unslash($_POST['fic_billing_nonce']) : '';
        if (!wp_verify_nonce($nonce, self::NONCE)) { pmpro_setMessage(__('Il modulo di fatturazione è scaduto. Ricarica la pagina e riprova.', 'fatture-in-cloud-sync'), 'pmpro_error'); return false; }
        $data = isset($_POST['fic_billing']) && is_array($_POST['fic_billing']) ? wp_unslash($_POST['fic_billing']) : [];
        $valid = self::validate($data);
        if (is_wp_error($valid)) { pmpro_setMessage($valid->get_error_message(), 'pmpro_error'); return false; }
        global $pmpro_level, $gateway;
        if (PMPro_FIC_Checkout_Tax::enabled() && isset($gateway) && $gateway !== 'paypal') {
            pmpro_setMessage(__('Questo checkout richiede il pagamento PayPal. Contatta l’assistenza.', 'fatture-in-cloud-sync'), 'pmpro_error');
            return false;
        }
        $tax = $this->tax->prepare($valid, $pmpro_level);
        if (is_wp_error($tax)) { pmpro_setMessage($tax->get_error_message(), 'pmpro_error'); return false; }
        if (($tax['rule'] ?? '') === PMPro_FIC_VIES::RULE && !$this->confirm_eu_quote($valid, $tax)) {
            $this->tax->reset();
            pmpro_setMessage(__('Verifica VIES completata. Controlla il riepilogo B2B UE e conferma nuovamente per proseguire con PayPal.', 'fatture-in-cloud-sync'), 'pmpro_alert');
            return false;
        }
        $this->tax_rule = $tax;
        $this->validated = $valid;
        return true;
    }

    /** Two server submissions: verify and show the exact quote, then authorize that quote. */
    private function confirm_eu_quote(array $data, array $tax): bool {
        $quote = ['data'=>$data, 'tax'=>$tax, 'user_id'=>get_current_user_id(), 'config'=>PMPro_FIC_VIES::options()];
        // Store only a fingerprint: no credentials or additional customer copy in the quote token.
        $fingerprint = hash('sha256', wp_json_encode($quote));
        $token = isset($_POST['fic_eu_quote']) && is_string($_POST['fic_eu_quote']) ? $_POST['fic_eu_quote'] : '';
        if (preg_match('/^[a-f0-9-]{36}$/D', $token) && get_transient('pmpro_fic_quote_' . $token) === $fingerprint) {
            $this->eu_quote = ['token'=>$token, 'tax'=>$tax];
            return true;
        }
        $token = wp_generate_uuid4();
        set_transient('pmpro_fic_quote_' . $token, $fingerprint, PMPro_FIC_VIES::TTL);
        $this->eu_quote = ['token'=>$token, 'tax'=>$tax];
        return false;
    }

    public function attach_order($order) {
        if (!is_object($order) || $this->validated === null || !self::required()) return $order;
        if ($this->tax_rule !== null) $this->check_tax_order($order, $this->tax_rule);
        $this->pending[spl_object_hash($order)] = ['data' => $this->validated, 'tax' => $this->tax_rule];
        return $order;
    }

    private function check_tax_order($order, array $tax): void {
        if (($tax['rule'] ?? '') === PMPro_FIC_VIES::RULE && !PMPro_FIC_VIES::evidence_valid($tax['vies'] ?? null, $this->validated ?? [], PMPro_FIC_VIES::TTL)) {
            PMPro_FIC_Checkout_Tax::stop(new WP_Error('vies_expired', __('La verifica VIES è scaduta. Riparti dal checkout prima di pagare.', 'fatture-in-cloud-sync')));
        }
        if (($order->gateway ?? '') !== 'paypal' || (int) ($order->membership_id ?? 0) !== $tax['level_id']) {
            PMPro_FIC_Checkout_Tax::stop(new WP_Error('tax_order', __('Piano o metodo di pagamento cambiato. Riparti dal checkout.', 'fatture-in-cloud-sync')));
        }
        foreach (['subtotal' => 'net_cents', 'tax' => 'vat_cents', 'total' => 'gross_cents'] as $field => $component) {
            if (!is_numeric($order->$field ?? null) || (int) round((float) $order->$field * 100) !== $tax['initial'][$component]) {
                PMPro_FIC_Checkout_Tax::stop(new WP_Error('tax_order', __('Gli importi del pagamento sono cambiati. Ricarica il checkout prima di pagare.', 'fatture-in-cloud-sync')));
            }
        }
    }

    public function save_order($order): void {
        if (!is_object($order) || empty($order->id) || empty($order->user_id)) return;
        $pending = $this->pending[spl_object_hash($order)] ?? null;
        if ($pending === null) return; // Nessuna modifica per ordini admin, IPN o rinnovi.
        if ($pending['tax'] !== null) $this->check_tax_order($order, $pending['tax']);
        $existing = self::snapshot((int) $order->id);
        if ($pending['tax'] !== null && ($existing || is_wp_error($existing))) {
            if (is_wp_error($existing) || ($existing['tax'] ?? null) !== $pending['tax'] || ($existing['data'] ?? null) !== $pending['data']) {
                PMPro_FIC_Checkout_Tax::stop(new WP_Error('tax_snapshot_conflict', __('I dati fiscali salvati sono diversi dal checkout. Contatta l’assistenza prima di pagare.', 'fatture-in-cloud-sync')));
            }
        }
        if ($existing || is_wp_error($existing)) return; // La copia originale non viene sovrascritta.
        global $pmpro_currency;
        $snapshot = ['schema_version' => 1, 'order_id' => (int) $order->id, 'user_id' => (int) $order->user_id,
            'level_id' => (int) $order->membership_id, 'currency' => strtoupper((string) ($pmpro_currency ?: get_option('pmpro_currency', 'EUR'))),
            'captured_at' => current_time('mysql'), 'data' => $pending['data']];
        if ($pending['tax'] !== null) $snapshot['tax'] = $pending['tax'];
        if ((PMPro_FIC_VIES::options()['numbering'] ?? '') === 'split') $snapshot['numeration'] = '/P';
        add_pmpro_membership_order_meta((int) $order->id, self::META, $snapshot, true);
        $stored = self::snapshot((int) $order->id);
        if ((!$stored || is_wp_error($stored) || $stored !== $snapshot) && in_array((string) $order->status, ['token', 'review'], true)) {
            wp_die(__('Impossibile salvare i dati di fatturazione. Riparti dal checkout prima di completare il pagamento.', 'fatture-in-cloud-sync'), __('Dati di fatturazione non salvati', 'fatture-in-cloud-sync'), ['response' => 503]);
        }
    }

    public function before_paypal($order): void {
        if (!is_object($order) || !isset($this->pending[spl_object_hash($order)])) return;
        $this->save_order($order);
        $saved = self::snapshot((int) $order->id);
        if (!$saved || is_wp_error($saved) || (int) $saved['user_id'] !== (int) $order->user_id || (int) $saved['level_id'] !== (int) $order->membership_id) wp_die(__('Impossibile salvare i dati di fatturazione. Riparti dal checkout prima di completare il pagamento.', 'fatture-in-cloud-sync'), __('Dati di fatturazione non salvati', 'fatture-in-cloud-sync'), ['response' => 503]);
    }

    public function save_profile($user_id, $order): void {
        if (!is_object($order) || (int) $order->user_id !== (int) $user_id || (string) $order->status !== 'success') return;
        $saved = self::snapshot((int) $order->id);
        if ($saved && !is_wp_error($saved) && (int) $saved['user_id'] === (int) $user_id) update_user_meta((int) $user_id, self::PROFILE, $saved['data']);
    }

    public function assets(): void {
        if (!function_exists('pmpro_is_checkout') || !pmpro_is_checkout()) return;
        $root = dirname(__DIR__);
        wp_enqueue_style('pmpro-fic-billing', plugins_url('assets/billing-checkout.css', $root . '/fatture-in-cloud-sync.php'), [], (string) filemtime($root . '/assets/billing-checkout.css'));
        wp_enqueue_script('pmpro-fic-billing', plugins_url('assets/billing-checkout.js', $root . '/fatture-in-cloud-sync.php'), [], (string) filemtime($root . '/assets/billing-checkout.js'), true);
    }

    public function render(): void {
        if (!self::required()) return;
        global $pmpro_review;
        if (is_object($pmpro_review) && !empty($pmpro_review->id)) {
            $saved = $this->review_snapshot();
            if (is_wp_error($saved)) return;
            $data = $saved['data'];
            echo ('<section class="fic-billing"><h2>' . esc_html__('Dati di fatturazione', 'fatture-in-cloud-sync') . '</h2><p>') . esc_html($data['name']) . '<br>' . esc_html($data['street'] . ', ' . $data['zip'] . ' ' . $data['city'] . ' (' . $data['province'] . ') — ' . (PMPro_FIC_VIES::countries()[$data['country']] ?? __('Italia', 'fatture-in-cloud-sync'))) . ('</p><p>' . esc_html__('Email:', 'fatture-in-cloud-sync') . ' ') . esc_html($data['email']) . '</p></section>';
            return;
        }
        $profile = get_current_user_id() > 0 ? get_user_meta(get_current_user_id(), self::PROFILE, true) : [];
        $data = is_array($profile) ? $profile : [];
        if (isset($_POST['fic_billing']) && is_array($_POST['fic_billing'])) $data = wp_unslash($_POST['fic_billing']);
        $user = wp_get_current_user();
        if (!isset($data['email'])) $data['email'] = $user->ID ? $user->user_email : '';
        $type = self::field($data, 'customer_type') === 'business' ? 'business' : 'private';
        $this->render_type = $type;
        $extended = PMPro_FIC_Checkout_Tax::enabled();
        $country = array_key_exists('country', $data) ? strtoupper(self::field($data, 'country')) : 'IT';
        $this->render_eu = $extended && PMPro_FIC_VIES::enabled() && $type === 'business' && PMPro_FIC_VIES::is_eu($country);
        echo '<fieldset class="fic-billing pmpro_form_fieldset" data-fic-billing data-fic-eu="' . (PMPro_FIC_VIES::enabled() && $extended ? '1' : '0') . '" data-fic-tax-label="' . esc_attr__('Codice fiscale', 'fatture-in-cloud-sync') . '" data-fic-tax-optional="' . esc_attr__('Codice fiscale (facoltativo)', 'fatture-in-cloud-sync') . '"><legend>' . esc_html__('Dati di fatturazione', 'fatture-in-cloud-sync') . '</legend><p>' . esc_html($extended
            ? __('Inserisci i dati dell’intestatario della fattura. Per le aziende UE abilitate, verifica VIES e conferma il riepilogo prima di pagare. Le altre casistiche estere richiedono assistenza.', 'fatture-in-cloud-sync')
            : __('Inserisci i dati dell’intestatario della fattura. Attualmente sono disponibili indirizzi di fatturazione in Italia.', 'fatture-in-cloud-sync')) . '</p>';
        wp_nonce_field(self::NONCE, 'fic_billing_nonce');
        echo ('<div class="fic-billing-field"><label for="fic-type">' . esc_html__('Acquisto come', 'fatture-in-cloud-sync') . '</label><select id="fic-type" name="fic_billing[customer_type]">');
        foreach (['private' => __('Privato', 'fatture-in-cloud-sync'), 'business' => __('Azienda / professionista', 'fatture-in-cloud-sync')] as $key => $label) echo '<option value="' . esc_attr($key) . '" ' . selected($type, $key, false) . '>' . esc_html($label) . '</option>';
        echo '</select></div>';
        if ($extended) {
            echo '<div class="fic-billing-field"><label for="fic-country">' . esc_html__('Paese di fatturazione', 'fatture-in-cloud-sync') . '</label><select id="fic-country" name="fic_billing[country]" required>';
            $countries = PMPro_FIC_Checkout_Tax::countries();
            if (!isset($countries[$country])) echo '<option value="" selected>' . esc_html__('Seleziona un Paese', 'fatture-in-cloud-sync') . '</option>';
            foreach ($countries as $code => $label) echo '<option value="' . esc_attr($code) . '" ' . selected($country, $code, false) . '>' . esc_html($label) . '</option>';
            echo '</select></div><p class="fic-billing-assistance" data-fic-assisted role="status" aria-live="polite"' . ($country === 'IT' || $this->render_eu ? ' hidden' : '') . '>' . esc_html__('Per la fatturazione estera contatta l’assistenza prima del pagamento. Per aziende e professionisti UE è necessaria anche la verifica della partita IVA.', 'fatture-in-cloud-sync') . '</p>';
        }
        echo '<div data-fic-details><div data-fic-private class="fic-billing-grid"' . ($type === 'business' ? ' hidden' : '') . '>';
        $this->input('first_name', __('Nome', 'fatture-in-cloud-sync'), $data, true); $this->input('last_name', __('Cognome', 'fatture-in-cloud-sync'), $data, true);
        echo '</div><div data-fic-business class="fic-billing-grid"' . ($type === 'private' ? ' hidden' : '') . '>';
        $this->input('company', __('Ragione sociale / nome del professionista', 'fatture-in-cloud-sync'), $data, true); $this->input('vat_number', __('Partita IVA (con prefisso per altri Paesi UE)', 'fatture-in-cloud-sync'), $data, true);
        echo '</div><div class="fic-billing-grid">';
        $this->input('tax_code', __('Codice fiscale', 'fatture-in-cloud-sync'), $data, $type === 'private'); $this->input('email', __('Email per la fatturazione', 'fatture-in-cloud-sync'), $data, true, 'email');
        $this->input('street', __('Indirizzo e numero civico', 'fatture-in-cloud-sync'), $data, true); $this->input('zip', __('CAP', 'fatture-in-cloud-sync'), $data, true);
        $this->input('city', __('Città', 'fatture-in-cloud-sync'), $data, true); $this->input('province', __('Provincia / regione (sigla per Italia)', 'fatture-in-cloud-sync'), $data, true);
        if (!$extended) echo '<div class="fic-billing-field"><label for="fic-country">' . esc_html__('Paese di fatturazione', 'fatture-in-cloud-sync') . '</label><select id="fic-country" name="fic_billing[country]"><option value="IT">' . esc_html__('Italia', 'fatture-in-cloud-sync') . '</option></select></div>';
        echo '</div><div data-fic-business class="fic-billing-grid"' . ($type === 'private' ? ' hidden' : '') . '>';
        $this->input('recipient_code', __('Codice destinatario (facoltativo)', 'fatture-in-cloud-sync'), $data, false); $this->input('pec', __('PEC (facoltativa)', 'fatture-in-cloud-sync'), $data, false, 'email');
        if ($extended && PMPro_FIC_VIES::enabled()) {
            echo '<div data-fic-eu-declaration' . ($this->render_eu ? '' : ' hidden') . '><label><input type="checkbox" name="fic_billing[professional_use]" value="1"' . ($this->render_eu ? ' required' : ' disabled') . (self::field($data, 'professional_use') === '1' ? ' checked' : '') . '> ' . esc_html__('Acquisto per la mia attività professionale e sono stabilito nel Paese di fatturazione indicato.', 'fatture-in-cloud-sync') . '</label></div>';
        }
        echo ('<p class="fic-billing-help"' . ($this->render_eu ? ' hidden' : '') . '>' . esc_html__('Se non hai codice destinatario o PEC, puoi lasciare entrambi vuoti.', 'fatture-in-cloud-sync') . '</p></div>');
        if ($this->eu_quote !== null) {
            echo '<div data-fic-eu-quote role="status"><strong>' . esc_html__('Riepilogo B2B UE verificato', 'fatture-in-cloud-sync') . '</strong><p>' . esc_html(PMPro_FIC_VIES::CLAUSE) . '</p>';
            foreach (['initial'=>__('Pagamento iniziale', 'fatture-in-cloud-sync'), 'recurring'=>__('Ogni rinnovo', 'fatture-in-cloud-sync')] as $key=>$label) {
                if ($key === 'recurring' && !$this->eu_quote['tax'][$key]['gross_cents']) continue;
                echo '<p>' . esc_html($label . ': ' . number_format($this->eu_quote['tax'][$key]['gross_cents']/100, 2, ',', '.') . ' EUR — ' . __('IVA italiana: 0,00 EUR', 'fatture-in-cloud-sync')) . '</p>';
            }
            echo '<input type="hidden" name="fic_eu_quote" value="' . esc_attr($this->eu_quote['token']) . '"></div>';
        }
        echo '</div></fieldset>';
    }

    private function input(string $key, string $label, array $data, bool $required, string $type = 'text'): void {
        $id = 'fic-' . $key;
        $maxlength = ['zip' => 20, 'province' => 100, 'vat_number' => 20, 'tax_code' => 16, 'recipient_code' => 7];
        $disabled = ($this->render_type === 'private' && in_array($key, ['company','vat_number','recipient_code','pec'], true))
            || ($this->render_type === 'business' && in_array($key, ['first_name','last_name'], true));
        if ($this->render_eu && in_array($key, ['zip','province'], true)) $required = false;
        if ($this->render_eu && in_array($key, ['tax_code','recipient_code','pec'], true)) { $disabled = true; $required = false; }
        echo '<div class="fic-billing-field"><label for="' . esc_attr($id) . '">' . esc_html($label) . '</label><input id="' . esc_attr($id) . '" name="fic_billing[' . esc_attr($key) . ']" type="' . esc_attr($type) . '" value="' . esc_attr(self::field($data, $key)) . '" maxlength="' . ($maxlength[$key] ?? 200) . '"' . ($required ? ' required' : '') . ($disabled ? ' disabled' : '') . '></div>';
    }
}
