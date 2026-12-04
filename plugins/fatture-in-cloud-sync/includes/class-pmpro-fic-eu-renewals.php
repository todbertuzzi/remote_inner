<?php
if (!defined('ABSPATH')) exit;

/** Sandbox monitoring only: this class never changes or suspends PayPal charges. */
final class PMPro_FIC_EU_Renewals {
    const HOOK = 'pmpro_fic_vies_renewal_check';
    const INTERVAL = 43200;
    const MAX_AGE = 86400;

    public static function key(string $subscription): string { return 'pmpro_fic_vies_renewal_' . hash('sha256', $subscription); }

    public static function schedule(array $policy) {
        if (($policy['snapshot']['tax']['rule'] ?? '') !== PMPro_FIC_VIES::RULE) return true;
        $args = [$policy['subscription_id']];
        if (wp_next_scheduled(self::HOOK, $args)) return true;
        $scheduled = wp_schedule_single_event(time() + self::INTERVAL, self::HOOK, $args);
        return $scheduled && !is_wp_error($scheduled) ? true : new WP_Error('vies_schedule', 'Ricontrollo VIES non programmato: controlla WP-Cron. Gli addebiti PayPal non sono sospesi.');
    }

    public static function start(array $policy) {
        if (($policy['snapshot']['tax']['rule'] ?? '') !== PMPro_FIC_VIES::RULE) return true;
        $key = self::key($policy['subscription_id']);
        $state = ['policy_hash'=>hash('sha256', wp_json_encode($policy)), 'checked_at'=>time(), 'status'=>'valid',
            'evidence'=>$policy['snapshot']['tax']['vies'], 'message'=>'Verifica VIES del checkout; ricontrollo programmato ogni 12 ore.'];
        add_option($key, $state, '', false);
        if (!is_array(get_option($key, null))) return new WP_Error('vies_storage', 'Impossibile salvare il monitor VIES.');
        return self::schedule($policy);
    }

    public static function check(string $subscription) {
        if (!(defined('DOING_CRON') && DOING_CRON) && !current_user_can('manage_options')) return new WP_Error('forbidden', 'Verifica riservata al cron o agli amministratori.');
        if (!preg_match('/^I-[A-Z0-9]{5,32}$/D', $subscription)) return new WP_Error('vies_subscription', 'Abbonamento non valido.');
        $policy = PMPro_FIC_Atomic_Store::read(PMPro_FIC_Renewals::key($subscription));
        if (!is_array($policy) || ($policy['snapshot']['tax']['rule'] ?? '') !== PMPro_FIC_VIES::RULE) return new WP_Error('vies_policy', 'Autorizzazione B2B UE non disponibile.');
        $scheduled = self::schedule($policy);
        $key = self::key($subscription);
        $state = ['policy_hash'=>hash('sha256', wp_json_encode($policy)), 'checked_at'=>time(), 'status'=>'attention', 'message'=>''];
        if (get_option('pmpro_gateway', '') !== 'paypal' || get_option('pmpro_gateway_environment', '') !== 'sandbox'
            || !PMPro_FIC_VIES::enabled() || !PMPro_FIC_Checkout_Tax::enabled()
            || ($policy['snapshot']['tax']['vies']['seller']['vat_number'] ?? '') !== (PMPro_FIC_VIES::options()['seller_vat'] ?? '')) {
            $result = new WP_Error('vies_configuration', 'Configurazione B2B UE modificata: verifica manuale necessaria.');
        } else {
            $data = PMPro_FIC_Billing::validate($policy['snapshot']['data'], true);
            $result = is_wp_error($data) ? $data : PMPro_FIC_VIES::verify($data, true);
        }
        if (is_wp_error($result)) {
            $state['code'] = $result->get_error_code();
            $state['message'] = $result->get_error_message() . ' Intervenire prima del prossimo rinnovo: gli addebiti PayPal non sono sospesi.';
        } else {
            $state['status'] = 'valid'; $state['evidence'] = $result;
            $state['message'] = 'VIES confermato. Ricontrolli ogni 12 ore; validità tecnica 24 ore, solo per il collaudo.';
        }
        if (is_wp_error($scheduled)) { $state['status'] = 'attention'; $state['message'] = $scheduled->get_error_message(); }
        update_option($key, $state, false);
        return get_option($key, null) === $state ? ['message'=>$state['message']] : new WP_Error('vies_storage', 'Salvataggio ricontrollo VIES non riuscito.');
    }

    public static function evidence(array $policy) {
        $state = get_option(self::key($policy['subscription_id']), []);
        if (!is_array($state) || ($state['policy_hash'] ?? '') !== hash('sha256', wp_json_encode($policy))
            || ($state['status'] ?? '') !== 'valid' || !PMPro_FIC_VIES::evidence_valid($state['evidence'] ?? null, $policy['snapshot']['data'], self::MAX_AGE)) return null;
        return $state['evidence'];
    }

    public static function guard(array $snapshot, ?array $payment = null) {
        if (($snapshot['tax']['rule'] ?? '') !== PMPro_FIC_VIES::RULE) return true;
        $evidence = $snapshot['renewal_vies'] ?? null;
        $paid_at = $payment === null ? null : PMPro_FIC_Payments::timestamp($payment['paid_at'] ?? null);
        if (!PMPro_FIC_VIES::evidence_valid($evidence, $snapshot['data']) || ($paid_at !== null
            && ($paid_at < $evidence['checked_at'] || $paid_at - $evidence['checked_at'] > self::MAX_AGE))) {
            return new WP_Error('vies_renewal_review', 'Manca una verifica VIES positiva nelle 24 ore precedenti l’incasso. Gestire il rinnovo con assistenza: il blocco del documento non sospende gli addebiti PayPal.');
        }
        return true;
    }

    public static function status(array $policy): string {
        if (($policy['snapshot']['tax']['rule'] ?? '') !== PMPro_FIC_VIES::RULE) return '';
        $state = get_option(self::key($policy['subscription_id']), []);
        $valid = self::evidence($policy) !== null;
        return ' VIES: ' . ($valid ? 'valido' : 'da verificare / scaduto') . '. ' . ($state['message'] ?? 'Ricontrollo non disponibile. Gli addebiti PayPal non sono sospesi.');
    }
}
