<?php
if (!defined('ABSPATH')) exit;
require_once __DIR__ . '/class-pmpro-fic-vies.php';

/** First fiscal increment: opt-in Italian net prices, only for new PayPal Sandbox checkouts. */
final class PMPro_FIC_Checkout_Tax {
    const OPTION = 'pmpro_fic_checkout_tax';
    const GROUP = 'pmpro_fic_checkout_tax_group';
    private $checkout = null;
    private $display_quote = null;

    public function __construct() {
        add_filter('pmpro_tax', [$this, 'tax'], 50, 3);
        add_filter('pmpro_tax', [$this, 'guard_tax'], PHP_INT_MAX, 3);
        add_filter('pmpro_level_cost_text', [$this, 'cost_text'], 50, 4);
        add_action('admin_init', [$this, 'register_settings']);
    }

    public static function enabled(): bool { return get_option(self::OPTION, '0') === '1'; }

    public function register_settings(): void {
        register_setting(self::GROUP, self::OPTION, ['sanitize_callback' => [$this, 'sanitize'], 'default' => '0']);
    }

    public function sanitize($input): string {
        $old = self::enabled() ? '1' : '0';
        if (!current_user_can('manage_options')) return $old;
        if ($input === '0') return '0';
        $error = $input === '1' ? self::environment() : new WP_Error('tax_setting', 'Impostazione fiscale non valida.');
        if (is_wp_error($error)) {
            add_settings_error(self::OPTION, $error->get_error_code(), $error->get_error_message());
            return $old;
        }
        return '1';
    }

    private static function environment() {
        global $pmpro_currency;
        if (get_option('pmpro_gateway', '') !== 'paypal' || get_option('pmpro_gateway_environment', '') !== 'sandbox'
            || ($pmpro_currency ?: get_option('pmpro_currency', '')) !== 'EUR') {
            return new WP_Error('tax_environment', __('Il calcolo IVA è disponibile soltanto con PayPal Sandbox e valuta EUR. Contatta l’assistenza.', 'fatture-in-cloud-sync'));
        }
        if ((float) get_option('pmpro_tax_rate', 0) !== 0.0) {
            return new WP_Error('tax_conflict', __('È già configurata un’imposta in PMPro. Contatta l’assistenza prima di procedere.', 'fatture-in-cloud-sync'));
        }
        return true;
    }

    /** Amounts are bounded, non-negative and rounded once to euro cents. */
    public static function amounts($net, int $rate = 2200) {
        if (!is_scalar($net) || !is_numeric($net) || !is_finite((float) $net) || (float) $net < 0 || (float) $net > 8196721) {
            return new WP_Error('tax_amount', __('Importo del piano non valido. Contatta l’assistenza.', 'fatture-in-cloud-sync'));
        }
        $cents = (int) round((float) $net * 100);
        $vat = (int) round($cents * $rate / 10000);
        return ['net_cents' => $cents, 'vat_cents' => $vat, 'gross_cents' => $cents + $vat];
    }

    public static function quote($level, string $country = 'IT') {
        if (!is_object($level) || (int) ($level->id ?? 0) < 1) return new WP_Error('tax_level', __('Piano non disponibile.', 'fatture-in-cloud-sync'));
        $rate = $country === 'IT' ? 2200 : 0;
        $initial = self::amounts($level->initial_payment ?? 0, $rate);
        $recurring = self::amounts($level->billing_amount ?? 0, $rate);
        if (is_wp_error($initial)) return $initial;
        if (is_wp_error($recurring)) return $recurring;
        if (!empty($level->trial_limit) || (float) ($level->trial_amount ?? 0) > 0 || ($initial['net_cents'] === 0 && $recurring['net_cents'] > 0)) {
            return new WP_Error('tax_trial', __('Questo piano richiede una verifica prima dell’acquisto. Contatta l’assistenza.', 'fatture-in-cloud-sync'));
        }
        return ['schema_version' => 1, 'rule' => $country === 'IT' ? 'it_standard_22_v1' : PMPro_FIC_VIES::RULE, 'country' => $country, 'currency' => 'EUR',
            'rate_basis_points' => $rate, 'stamp_duty_cents' => 0, 'level_id' => (int) $level->id,
            'initial' => $initial, 'recurring' => $recurring];
    }

    public function prepare(array $data, $level) {
        $this->checkout = null;
        $this->display_quote = null;
        if (!self::enabled()) return null;
        $allowed = self::environment();
        if (is_wp_error($allowed)) return $allowed;
        $country = $data['country'] ?? '';
        if ($country !== 'IT' && (!PMPro_FIC_VIES::enabled() || !PMPro_FIC_VIES::is_eu($country) || ($data['customer_type'] ?? '') !== 'business')) return self::country_error($country, $data['customer_type'] ?? '');
        $quote = self::quote($level, $country);
        if (is_wp_error($quote)) return $quote;
        if ($country !== 'IT') {
            $evidence = PMPro_FIC_VIES::verify($data);
            if (is_wp_error($evidence)) return $evidence;
            $quote['vies'] = $evidence;
            $quote['nature'] = 'N2.1';
        }
        $this->checkout = $quote;
        $this->display_quote = $quote;
        return $quote;
    }

    public function reset(): void { $this->checkout = null; }

    /** Do not derive historic tax rules from the current switch, profile, or plan price. */
    public static function validate_snapshot(array $snapshot) {
        if (!array_key_exists('tax', $snapshot)) return true; // Legacy snapshot.
        $tax = $snapshot['tax'];
        $eu = is_array($tax) && ($tax['rule'] ?? '') === PMPro_FIC_VIES::RULE;
        $country = $snapshot['data']['country'] ?? '';
        if ($eu && (!PMPro_FIC_VIES::is_eu($country) || ($snapshot['data']['customer_type'] ?? '') !== 'business'
            || ($snapshot['data']['professional_use'] ?? '') !== '1' || ($tax['nature'] ?? '') !== 'N2.1'
            || !PMPro_FIC_VIES::evidence_valid($tax['vies'] ?? null, $snapshot['data']))) return new WP_Error('tax_snapshot', 'Verifica VIES della copia fiscale non valida.');
        if (!is_array($tax) || ($tax['schema_version'] ?? null) !== 1 || ($tax['rule'] ?? '') !== ($eu ? PMPro_FIC_VIES::RULE : 'it_standard_22_v1')
            || ($tax['country'] ?? '') !== $country || (!$eu && $country !== 'IT')
            || ($tax['currency'] ?? '') !== 'EUR' || ($snapshot['currency'] ?? '') !== 'EUR'
            || ($tax['rate_basis_points'] ?? null) !== ($eu ? 0 : 2200) || ($tax['stamp_duty_cents'] ?? null) !== 0
            || ($tax['level_id'] ?? null) !== (int) ($snapshot['level_id'] ?? 0)) return new WP_Error('tax_snapshot', 'Regola fiscale dell’ordine non valida.');
        foreach (['initial', 'recurring'] as $key) {
            $amounts = $tax[$key] ?? null;
            if (!is_array($amounts) || !is_int($amounts['net_cents'] ?? null) || $amounts['net_cents'] < 0) return new WP_Error('tax_snapshot', 'Importi fiscali dell’ordine non validi.');
            $expected = self::amounts($amounts['net_cents'] / 100, $tax['rate_basis_points']);
            if (is_wp_error($expected) || $amounts !== $expected) return new WP_Error('tax_snapshot', 'Importi fiscali dell’ordine incoerenti.');
        }
        return true;
    }

    public static function order_amounts($order, array $snapshot) {
        $valid = self::validate_snapshot($snapshot);
        if (is_wp_error($valid)) return $valid;
        if (!isset($snapshot['tax'])) return null;
        $amounts = $snapshot['tax'][($snapshot['origin'] ?? '') === 'renewal' ? 'recurring' : 'initial'];
        if (!is_numeric($order->total ?? null) || (int) round((float) $order->total * 100) !== $amounts['gross_cents']) {
            return new WP_Error('tax_order_mismatch', 'Il totale dell’ordine non corrisponde agli importi fiscali salvati. Nessun documento creato.');
        }
        return $amounts;
    }

    private function rule_for_order($order) {
        if (!is_object($order)) return null;
        $rule = null;
        if (!empty($order->id)) {
            $raw = get_pmpro_membership_order_meta((int) $order->id, PMPro_FIC_Billing::META, true);
            if (!is_array($raw) || !array_key_exists('tax', $raw)) return null;
            $snapshot = PMPro_FIC_Billing::snapshot((int) $order->id);
            if (is_wp_error($snapshot)) {
                // A broken stored rule must never fall back to a new price calculation.
                self::stop($snapshot);
            }
            $rule = $snapshot['tax'] ?? null;
            if ((int) ($order->membership_id ?? 0) !== (int) $snapshot['level_id'] || (int) ($order->user_id ?? 0) !== (int) $snapshot['user_id']) {
                self::stop(new WP_Error('tax_owner', __('La regola fiscale non corrisponde all’ordine. Contatta l’assistenza.', 'fatture-in-cloud-sync')));
            }
        } elseif ($this->checkout !== null && (int) ($order->membership_id ?? 0) === $this->checkout['level_id']
            && ($order->gateway ?? '') === 'paypal') {
            $rule = $this->checkout;
        }
        if ($rule === null) return null;
        if (($order->gateway ?? '') !== 'paypal' || (($order->gateway_environment ?? '') ?: get_option('pmpro_gateway_environment', '')) !== 'sandbox') {
            self::stop(new WP_Error('tax_gateway', __('Pagamento non compatibile con la regola fiscale salvata. Contatta l’assistenza.', 'fatture-in-cloud-sync')));
        }
        return $rule;
    }

    public function tax($tax, $values, $order) {
        $rule = $this->rule_for_order($order);
        if ($rule === null) return $tax;
        $amounts = self::amounts($values['price'] ?? null, $rule['rate_basis_points']);
        if (is_wp_error($amounts)) self::stop($amounts);
        if (!in_array($amounts['net_cents'], [$rule['initial']['net_cents'], $rule['recurring']['net_cents']], true)) {
            self::stop(new WP_Error('tax_price_changed', __('Il prezzo è cambiato. Riparti dal checkout prima di pagare.', 'fatture-in-cloud-sync')));
        }
        $expected = $amounts['vat_cents'] / 100;
        if (!is_numeric($tax) || !is_finite((float) $tax) || ((float) $tax !== 0.0 && (int) round((float) $tax * 100) !== $amounts['vat_cents'])) {
            self::stop(new WP_Error('tax_conflict', __('Il calcolo delle imposte non è coerente. Contatta l’assistenza prima di pagare.', 'fatture-in-cloud-sync')));
        }
        return $expected; // Replace, never add a second tax.
    }

    public function guard_tax($tax, $values, $order) {
        if ($this->rule_for_order($order) === null) return $tax;
        $expected = $this->tax(0, $values, $order);
        if (!is_numeric($tax) || !is_finite((float) $tax) || abs((float) $tax - $expected) > 0.00001) {
            self::stop(new WP_Error('tax_filter_conflict', __('Un altro calcolo ha modificato l’IVA. Contatta l’assistenza prima di pagare.', 'fatture-in-cloud-sync')));
        }
        return $tax;
    }

    public static function stop($error): void {
        wp_die(esc_html($error->get_error_message()), esc_html__('Verifica del pagamento', 'fatture-in-cloud-sync'), ['response' => 409]);
    }

    public static function countries(): array {
        global $pmpro_countries;
        // PMPro supplies ISO codes and localized labels, including non-EU countries.
        $countries = ['IT' => __('Italia', 'fatture-in-cloud-sync')];
        foreach (is_array($pmpro_countries) ? $pmpro_countries : [] as $code => $label) {
            if (is_string($code) && preg_match('/^[A-Z]{2}$/D', $code) && is_string($label) && $code !== 'IT') $countries[$code] = $label;
        }
        return $countries;
    }

    public static function country_error(string $country, string $type) {
        if (!isset(self::countries()[$country])) return new WP_Error('billing_country', __('Seleziona un Paese di fatturazione valido.', 'fatture-in-cloud-sync'));
        $eu = explode(' ', 'AT BE BG HR CY CZ DK EE FI FR DE GR HU IE LV LT LU MT NL PL PT RO SK SI ES SE');
        if ($type === 'business' && in_array($country, $eu, true)) {
            return new WP_Error('billing_eu_assisted', __('Per acquistare come azienda o professionista di un altro Paese UE, contatta l’assistenza per la verifica della partita IVA e del trattamento fiscale prima del pagamento.', 'fatture-in-cloud-sync'));
        }
        return new WP_Error('billing_foreign_assisted', __('Per acquistare con un indirizzo di fatturazione fuori dall’Italia, contatta l’assistenza prima del pagamento.', 'fatture-in-cloud-sync'));
    }

    public function cost_text($text, $level, $tags = true, $short = false) {
        $checkout = function_exists('pmpro_is_checkout') && pmpro_is_checkout();
        // PMPro 3.8.9 serves this request through init, not admin-ajax.php.
        $discount = ($_REQUEST['action'] ?? null) === 'applydiscountcode' && function_exists('doing_action') && doing_action('init');
        if (!$checkout && !$discount) return $text;
        global $pmpro_review;
        if (is_object($pmpro_review) && !empty($pmpro_review->id)) return $text;
        if (!self::enabled() || !PMPro_FIC_Billing::required($level) || is_wp_error(self::environment())) return $text;
        $quote = $this->display_quote ?? self::quote($level);
        if (is_wp_error($quote)) return $text;
        if ($quote['rule'] === PMPro_FIC_VIES::RULE) {
            $summary = __('B2B UE verificato: IVA italiana non applicata.', 'fatture-in-cloud-sync');
            foreach (['initial'=>__('Pagamento iniziale', 'fatture-in-cloud-sync'), 'recurring'=>__('Ogni rinnovo', 'fatture-in-cloud-sync')] as $key=>$label) {
                if ($key === 'recurring' && !$quote[$key]['gross_cents']) continue;
                $summary .= ' ' . $label . ': ' . number_format($quote[$key]['gross_cents'] / 100, 2, ',', '.') . ' EUR.';
            }
            return $text . ($tags ? '<br><span class="fic-tax-summary">' . esc_html($summary) . '</span>' : ' ' . $summary);
        }
        $summary = __('I prezzi del piano sono al netto dell’IVA. Per la fatturazione in Italia:', 'fatture-in-cloud-sync');
        foreach (['initial' => __('Pagamento iniziale', 'fatture-in-cloud-sync'), 'recurring' => __('Ogni rinnovo', 'fatture-in-cloud-sync')] as $key => $label) {
            $a = $quote[$key];
            if ($key === 'recurring' && $a['net_cents'] === 0) continue;
            $summary .= ' ' . $label . ': ' . sprintf(__('netto %1$s € + IVA 22%% %2$s € = totale %3$s €.', 'fatture-in-cloud-sync'),
                number_format($a['net_cents'] / 100, 2, ',', '.'), number_format($a['vat_cents'] / 100, 2, ',', '.'), number_format($a['gross_cents'] / 100, 2, ',', '.'));
        }
        $summary .= ' ' . (PMPro_FIC_VIES::enabled() ? __('Per aziende e professionisti UE, il totale senza IVA italiana sarà mostrato dopo la verifica VIES e prima del pagamento.', 'fatture-in-cloud-sync') : __('Per la fatturazione estera è necessaria assistenza prima del pagamento.', 'fatture-in-cloud-sync'));
        return $text . ($tags ? '<br><span class="fic-tax-summary">' . esc_html($summary) . '</span>' : ' ' . $summary);
    }

    public static function render_settings(): void {
        echo '<section class="fic-card"><h2>Prezzi netti e IVA al checkout</h2>';
        settings_errors(self::OPTION);
        echo '<p>Primo incremento: nuovi acquisti italiani con il gateway PayPal Sandbox, in EUR. I prezzi iniziali e ricorrenti dei piani devono essere netti. Il plugin applica il 22% e conserva gli importi nell’ordine. Gli abbonamenti già avviati mantengono gli addebiti concordati.</p>';
        echo '<form method="post" action="options.php">'; settings_fields(self::GROUP);
        echo '<input type="hidden" name="' . esc_attr(self::OPTION) . '" value="0"><label><input type="checkbox" name="' . esc_attr(self::OPTION) . '" value="1"' . (self::enabled() ? ' checked' : '') . '> Abilita netto + IVA 22% sui nuovi checkout italiani Sandbox</label>';
        echo '<p>Prima di attivare: verificare prezzi netti dei piani e aliquota FIC al 22%; disabilitare l’eventuale imposta standard PMPro e verificare altri plugin fiscali. Per il B2B UE abilita separatamente VIES nelle impostazioni di collegamento. Le numerazioni /P e /R sono selezionabili nelle stesse impostazioni. Nessun invio SdI o email.</p>';
        submit_button('Salva calcolo IVA'); echo '</form></section>';
    }
}
