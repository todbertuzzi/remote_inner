<?php
/** Run: php plugins/scrivania-collaborativa-api/tests/invite-limit.php */
require __DIR__ . '/editor-permissions.php';

// Stop at session creation: accepted requests must never send actual invitations.
class InviteLimitAccepted extends RuntimeException {}
function wp_unslash($value) { return $value; }
function sanitize_email($value) { return filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : ''; }
function esc_html($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function wp_timezone() { return new DateTimeZone('Europe/Rome'); }
function wp_generate_password(...$args) { throw new InviteLimitAccepted(); }
function gim_normalize_scrivania_deck_id($value) { return intval($value); }
function gim_parse_scrivania_schedule($date, $time) { return new DateTimeImmutable("$date $time"); }
function gim_create_or_get_session(...$args) { throw new InviteLimitAccepted(); }

$test_user_id = 1;
$test_tiers[1] = 'professional';
$emails = array_map(fn($n) => "guest$n@example.test", range(1, 9));
$initial_checks = $checks;
foreach ([['Scrivania_Ajax', 'attiva_scrivania'], 'gim_attiva_scrivania'] as $handler) {
    foreach (['json', 'html'] as $format) {
        foreach (['eight', 'nine', 'duplicates'] as $scenario) {
            foreach (['string', 'array'] as $input_type) {
                $recipients = $scenario === 'nine' ? $emails : array_slice($emails, 0, 8);
                if ($scenario === 'duplicates') $recipients[] = $recipients[0];
                $_POST = [
                    'email_destinatario' => $input_type === 'string' ? implode(',', $recipients) : $recipients,
                    'data_invito' => '2026-12-10', 'ora_invito' => '15:00', 'mazzo_id' => 1,
                    'response_format' => $format,
                ];
                $test_http_status = 200;
                $writes_before = $wpdb->writes;
                $accepted = false;
                $rejection = null;
                ob_start();
                try {
                    call_user_func($handler);
                    throw new RuntimeException('Handler must accept or reject explicitly');
                } catch (InviteLimitAccepted $e) {
                    $accepted = true;
                } catch (AjaxDenied $e) {
                    $rejection = $e;
                } finally {
                    $output = ob_get_clean();
                }
                check($accepted === ($scenario !== 'nine'), 'Accept 8 unique invitees, reject 9');
                check($wpdb->writes === $writes_before, 'Validation precedes database writes');
                if ($scenario === 'nine') {
                    check($rejection && $rejection->getCode() === 400, 'Over-limit request returns 400');
                    check(str_contains($output . $rejection->getMessage(), 'massimo 8'), 'Explain invite limit');
                }
            }
        }
    }
}
echo 'PASS: ' . ($checks - $initial_checks) . " invite-limit checks (8/9, duplicates, JSON/HTML, both handlers).\n";
