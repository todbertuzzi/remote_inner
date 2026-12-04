<?php
if (!defined('ABSPATH')) exit;

/** Server-only VIES checks. No client-supplied verification is trusted. */
final class PMPro_FIC_VIES {
    const RULE = 'eu_b2b_7ter_v1';
    const TTL = 900;
    const CLAUSE = 'Operazione non soggetta a IVA italiana ai sensi dell’art. 7-ter del DPR 633/1972 — inversione contabile';
    const ENDPOINT = 'https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number';

    public static function countries(): array {
        return ['AT'=>'Austria','BE'=>'Belgio','BG'=>'Bulgaria','HR'=>'Croazia','CY'=>'Cipro','CZ'=>'Repubblica Ceca',
            'DK'=>'Danimarca','EE'=>'Estonia','FI'=>'Finlandia','FR'=>'Francia','DE'=>'Germania','GR'=>'Grecia',
            'HU'=>'Ungheria','IE'=>'Irlanda','LV'=>'Lettonia','LT'=>'Lituania','LU'=>'Lussemburgo','MT'=>'Malta',
            'NL'=>'Paesi Bassi','PL'=>'Polonia','PT'=>'Portogallo','RO'=>'Romania','SK'=>'Slovacchia','SI'=>'Slovenia','ES'=>'Spagna','SE'=>'Svezia'];
    }

    public static function options(): array {
        $options = get_option('pmpro_fic_sync_options', []);
        return is_array($options) ? $options : [];
    }

    public static function enabled(): bool { return (self::options()['eu_enabled'] ?? '') === '1'; }
    public static function is_eu(string $country): bool { return isset(self::countries()[$country]); }
    public static function prefix(string $country): string { return $country === 'GR' ? 'EL' : $country; }
    public static function nature($value): string { return in_array($value, ['2.1', 'N2.1'], true) ? 'N2.1' : ''; }

    public static function vat(string $country, string $number) {
        $number = strtoupper((string) preg_replace('/[\s.\-]+/', '', $number));
        $prefix = self::prefix($country);
        if (substr($number, 0, 2) === $prefix || ($country === 'GR' && substr($number, 0, 2) === 'GR')) $number = substr($number, 2);
        $patterns = ['IT'=>'[0-9]{11}','AT'=>'U[0-9]{8}','BE'=>'[01][0-9]{9}','BG'=>'[0-9]{9,10}','HR'=>'[0-9]{11}',
            'CY'=>'[0-9]{8}[A-Z]','CZ'=>'[0-9]{8,10}','DK'=>'[0-9]{8}','EE'=>'[0-9]{9}','FI'=>'[0-9]{8}',
            'FR'=>'[A-Z0-9]{2}[0-9]{9}','DE'=>'[0-9]{9}','GR'=>'[0-9]{9}','HU'=>'[0-9]{8}',
            'IE'=>'(?:[0-9]{7}[A-Z]{1,2}|[0-9][A-Z*+][0-9]{5}[A-Z])','LV'=>'[0-9]{11}','LT'=>'(?:[0-9]{9}|[0-9]{12})',
            'LU'=>'[0-9]{8}','MT'=>'[0-9]{8}','NL'=>'[0-9]{9}B[0-9]{2}','PL'=>'[0-9]{10}','PT'=>'[0-9]{9}',
            'RO'=>'[0-9]{2,10}','SK'=>'[0-9]{10}','SI'=>'[0-9]{8}','ES'=>'[A-Z0-9][0-9]{7}[A-Z0-9]','SE'=>'[0-9]{12}'];
        if (!isset($patterns[$country]) || !preg_match('/^' . $patterns[$country] . '$/D', $number)) {
            return new WP_Error('vies_format', __('Controlla la partita IVA e il Paese di fatturazione.', 'fatture-in-cloud-sync'));
        }
        return $prefix . $number;
    }

    public static function binding(array $data): string {
        $fields = [];
        foreach (['country','customer_type','company','vat_number','street','zip','city','province','professional_use'] as $key) $fields[$key] = $data[$key] ?? '';
        return hash('sha256', wp_json_encode($fields));
    }

    private static function normalized(string $text): string {
        if (function_exists('remove_accents')) $text = remove_accents($text);
        $text = function_exists('mb_strtoupper') ? mb_strtoupper($text, 'UTF-8') : strtoupper($text);
        return (string) preg_replace('/[^\p{L}\p{N}]/u', '', $text);
    }

    private static function unavailable() {
        return new WP_Error('vies_unavailable', __('VIES è temporaneamente indisponibile. Riprova; se il problema persiste contatta l’assistenza prima di pagare.', 'fatture-in-cloud-sync'));
    }

    private static function request(string $country, string $vat, string $seller, array $data = []) {
        $body = ['countryCode'=>self::prefix($country), 'vatNumber'=>substr($vat, 2), 'requesterMemberStateCode'=>'IT', 'requesterNumber'=>substr($seller, 2)];
        if ($data) $body += ['traderName'=>$data['company'], 'traderStreet'=>$data['street'], 'traderPostalCode'=>$data['zip'], 'traderCity'=>$data['city']];
        // One bounded retry for technical errors; a negative result is never retried as an outage.
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $response = wp_remote_post(self::ENDPOINT, ['timeout'=>8, 'redirection'=>0, 'limit_response_size'=>32768,
                'headers'=>['Content-Type'=>'application/json', 'Accept'=>'application/json'], 'body'=>wp_json_encode($body)]);
            if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) continue;
            $result = json_decode(wp_remote_retrieve_body($response), true);
            if (!is_array($result) || !empty($result['errorWrappers']) || ($result['actionSucceed'] ?? true) !== true
                || !is_bool($result['valid'] ?? null) || ($result['countryCode'] ?? '') !== $body['countryCode']
                || ($result['vatNumber'] ?? '') !== $body['vatNumber'] || !is_string($result['requestDate'] ?? null)
                || strtotime($result['requestDate']) === false || abs(time() - strtotime($result['requestDate'])) > 86400) continue;
            $malformed = false;
            foreach (['name','address','requestIdentifier','traderNameMatch','traderStreetMatch','traderPostalCodeMatch','traderCityMatch'] as $field) {
                if (isset($result[$field]) && !is_string($result[$field])) $malformed = true;
            }
            if ($malformed) continue;
            if (!$result['valid']) return new WP_Error('vies_invalid', __('La partita IVA non risulta valida per operazioni UE nel VIES. Contatta l’assistenza prima del pagamento.', 'fatture-in-cloud-sync'));
            return $result;
        }
        return self::unavailable();
    }

    public static function verify(array $data, bool $force = false) {
        $options = self::options();
        $seller = self::vat('IT', (string) ($options['seller_vat'] ?? ''));
        if (is_wp_error($seller) || !PMPro_FIC_Billing::valid_numeric_tax_id(substr($seller, 2))) return new WP_Error('vies_seller', __('Verifica fiscale del venditore non disponibile. Contatta l’assistenza.', 'fatture-in-cloud-sync'));
        $key = 'pmpro_fic_vies_' . hash('sha256', self::binding($data) . $seller);
        $cached = get_transient($key);
        if (!$force && is_array($cached) && self::evidence_valid($cached, $data, self::TTL)) return $cached;
        if (!$force && is_array($cached) && ($cached['retry_after'] ?? 0) > time()) return new WP_Error($cached['code'], $cached['message']);
        $seller_key = 'pmpro_fic_vies_seller_' . hash('sha256', $seller);
        $seller_check = get_transient($seller_key);
        if ($force || !is_array($seller_check) || ($seller_check['checked_at'] ?? 0) < time() - self::TTL) {
            $result = self::request('IT', $seller, $seller);
            if (is_wp_error($result)) return new WP_Error('vies_seller', __('Verifica VIES del venditore non riuscita. Riprova o contatta l’assistenza.', 'fatture-in-cloud-sync'));
            $seller_check = ['vat_number'=>$seller, 'checked_at'=>time(), 'request_date'=>$result['requestDate'], 'reference'=>sanitize_text_field((string) ($result['requestIdentifier'] ?? ''))];
            set_transient($seller_key, $seller_check, self::TTL);
        }
        $result = self::request($data['country'], $data['vat_number'], $seller, $data);
        if (!is_wp_error($result)) {
            $matched = true;
            $address = self::normalized((string) ($result['address'] ?? ''));
            foreach (['company'=>['traderNameMatch','name'], 'street'=>['traderStreetMatch',''], 'zip'=>['traderPostalCodeMatch',''], 'city'=>['traderCityMatch','']] as $field=>$keys) {
                $status = $result[$keys[0]] ?? 'NOT_PROCESSED';
                $value = self::normalized($data[$field]);
                if ($status === 'INVALID') { $matched = false; break; }
                if ($status === 'VALID') continue;
                if ($value === '' || ($field === 'company' ? $value !== self::normalized((string) ($result['name'] ?? '')) : strpos($address, $value) === false)) $matched = false;
            }
            if (!$matched) $result = new WP_Error('vies_identity', __('VIES non conferma la corrispondenza tra partita IVA, intestatario e indirizzo. Contatta l’assistenza per la verifica dei dati.', 'fatture-in-cloud-sync'));
        }
        if (is_wp_error($result)) {
            set_transient($key, ['code'=>$result->get_error_code(), 'message'=>$result->get_error_message(), 'retry_after'=>time()+60], 60);
            return $result;
        }
        $evidence = ['schema_version'=>1, 'status'=>'valid', 'identity'=>'matched', 'binding'=>self::binding($data),
            'country'=>$data['country'], 'vat_number'=>$data['vat_number'], 'checked_at'=>time(), 'request_date'=>$result['requestDate'],
            'reference'=>sanitize_text_field((string) ($result['requestIdentifier'] ?? '')), 'seller'=>$seller_check,
            'name'=>sanitize_text_field((string) ($result['name'] ?? '')), 'address'=>sanitize_text_field((string) ($result['address'] ?? ''))];
        foreach (['traderNameMatch','traderStreetMatch','traderPostalCodeMatch','traderCityMatch'] as $field) $evidence[$field] = sanitize_text_field((string) ($result[$field] ?? 'NOT_PROCESSED'));
        set_transient($key, $evidence, self::TTL);
        return $evidence;
    }

    public static function evidence_valid($evidence, array $data, int $max_age = 0): bool {
        return is_array($evidence) && ($evidence['schema_version'] ?? 0) === 1 && ($evidence['status'] ?? '') === 'valid'
            && ($evidence['identity'] ?? '') === 'matched' && ($evidence['binding'] ?? '') === self::binding($data)
            && ($evidence['vat_number'] ?? '') === ($data['vat_number'] ?? '') && ($evidence['country'] ?? '') === ($data['country'] ?? '')
            && is_int($evidence['checked_at'] ?? null) && $evidence['checked_at'] > 0 && $evidence['checked_at'] <= time() + 60
            && is_string($evidence['request_date'] ?? null) && strtotime($evidence['request_date']) !== false
            && is_int($evidence['seller']['checked_at'] ?? null) && $evidence['seller']['checked_at'] > 0
            && $evidence['seller']['checked_at'] <= $evidence['checked_at'] && $evidence['checked_at'] - $evidence['seller']['checked_at'] <= self::TTL
            && is_string($evidence['seller']['vat_number'] ?? null) && preg_match('/^IT[0-9]{11}$/D', $evidence['seller']['vat_number'])
            && (!$max_age || $evidence['checked_at'] >= time() - $max_age);
    }
}
