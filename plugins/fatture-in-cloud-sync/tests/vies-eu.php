<?php
/** php plugins/fatture-in-cloud-sync/tests/vies-eu.php */
define('PMPRO_FIC_TAX_BOOTSTRAP', true);
require __DIR__ . '/checkout-tax.php';
function wp_next_scheduled($hook, $args = []) { return $GLOBALS['events'][$hook . ':' . json_encode($args)] ?? false; }
function wp_schedule_single_event($at, $hook, $args = []) {
    if (!empty($GLOBALS['cron_error'])) return new WP_Error('cron', 'Cron failed');
    $GLOBALS['events'][$hook . ':' . json_encode($args)] = $at;
    return true;
}
function eu_data() { return array_replace(business_data(), ['country'=>'IE','company'=>'Example Ireland Limited','street'=>'1 Test Street',
    'city'=>'Dublin','zip'=>'D02 ABC1','province'=>'Dublin','vat_number'=>'IE1234567FA','professional_use'=>'1']); }
function vies_response($country = 'IE', array $changes = []) {
    return ['status'=>200, 'body'=>json_encode(array_replace(['countryCode'=>$country, 'vatNumber'=>$country === 'IT' ? '12345678903' : '1234567FA',
        'valid'=>true, 'requestDate'=>gmdate('c'), 'requestIdentifier'=>'verification-123', 'name'=>'Example Ireland Limited', 'address'=>'1 Test Street D02 ABC1 Dublin'], $changes))];
}
function eu_fixture($initial = 100, $recurring = 100) {
    $billing = tax_fixture(true, $initial, $recurring);
    $GLOBALS['options'] += ['seller_vat'=>'IT12345678903','eu_enabled'=>'1','eu_vat_id'=>'88','numbering'=>'split'];
    $GLOBALS['options']['seller_vat']='IT12345678903'; $GLOBALS['options']['eu_enabled']='1'; $GLOBALS['options']['eu_vat_id']='88'; $GLOBALS['options']['numbering']='split';
    $GLOBALS['settings_store']['pmpro_currency']='EUR';
    $GLOBALS['vies_requests']=[]; $GLOBALS['vies_responses']=[vies_response('IT'), vies_response()];
    $GLOBALS['events']=[]; $GLOBALS['cron_error']=false;
    return $billing;
}
function confirm_eu($billing, $data = null) {
    checkout_post($data ?? eu_data());
    check(!$billing->checkout_checks(true), 'First submit verifies VIES without authorizing payment');
    $html=render_billing($billing);
    check(str_contains($html,'Riepilogo B2B UE verificato') && str_contains($html,'100,00 EUR'), 'Exact verified initial and recurring quote is rendered');
    preg_match('/name="fic_eu_quote" value="([^"]+)"/', $html, $match);
    $_POST['fic_eu_quote']=$match[1] ?? '';
    check($billing->checkout_checks(true), 'Second submit confirms the server quote');
}
function save_eu_order($billing) {
    confirm_eu($billing);
    $order = new FiscalMemberOrder(); $order->gateway='paypal'; $order->membership_level=clone $GLOBALS['pmpro_level'];
    $order->subtotal=100; $order->tax=$order->getTaxForPrice(100); $order->total=100+$order->tax;
    $billing->attach_order($order); $order->status='token'; $order->saveOrder();
    return $order;
}
function eu_context() { return ['company_id'=>123,'company_name'=>'Test','token'=>'test-token','vat'=>['id'=>0,'value'=>22.0],
    'eu_vat'=>['id'=>88,'value'=>0.0,'ei_type'=>'N2.1'],'description'=>'Subscription']; }
function eu_invoice($snapshot) {
    unset($GLOBALS['orders'][$snapshot['order_id']]);
    $GLOBALS['orders'][42] = ['id'=>42,'total'=>'100.00'];
    $snapshot['order_id']=42; $GLOBALS['order_meta'][42][PMPro_FIC_Billing::META]=$snapshot;
    $service=new PMPro_FIC_Test_Orders(fn()=>eu_context());
    load_test_order($service);
    $GLOBALS['responses']=[response(['id'=>88,'value'=>0,'ei_type'=>'N2.1'])];
    $GLOBALS['totals_responses']=[response(['amount_net'=>100,'amount_vat'=>0,'amount_gross'=>100,'amount_due'=>100])];
    return [$service, $service->dispatch('preview_order', customer_input())];
}

$billing=eu_fixture();
$data=PMPro_FIC_Billing::validate(eu_data());
check($data['recipient_code']==='XXXXXXX' && $data['tax_code']==='' && $data['vat_number']==='IE1234567FA', 'Foreign identity canonicalized without Italian fields');
foreach (['ie 1234567fa','1234567FA','IE1234567FA'] as $vat) check(PMPro_FIC_VIES::vat('IE',$vat)==='IE1234567FA','Irish VAT prefix normalized');
check(PMPro_FIC_VIES::vat('GR','GR123456789')==='EL123456789','Greek ISO country maps to EL VAT prefix');
check(PMPro_FIC_VIES::vat('GR','EL123456789')==='EL123456789','Greek VIES prefix accepted');
foreach (['DE123456789','IE1234','<script>','IT12345678903'] as $vat) error_is(PMPro_FIC_VIES::vat('IE',$vat),'vies_format');
foreach (['CH','US','GB','XI'] as $country) error_is(PMPro_FIC_Billing::validate(array_replace(eu_data(),['country'=>$country])), in_array($country,['CH','US']) ? 'billing_foreign_assisted' : 'billing_country');
error_is(PMPro_FIC_Billing::validate(array_replace(eu_data(),['customer_type'=>'private'])),'billing_foreign_assisted');
error_is(PMPro_FIC_Billing::validate(array_replace(eu_data(),['professional_use'=>'0'])),'billing_professional');
$evidence=PMPro_FIC_VIES::verify($data);
check(PMPro_FIC_VIES::evidence_valid($evidence,$data,900),'Matching identity gets dated evidence');
check($evidence['reference']==='verification-123' && $evidence['seller']['vat_number']==='IT12345678903','Buyer and seller checks retained');
check(count($vies_requests)===2 && !isset($vies_requests[0][1]['headers']['Authorization']),'VIES never receives FIC credentials');
check($vies_requests[0][1]['redirection']===0 && $vies_requests[0][1]['timeout']===8,'VIES requests bounded with no redirects');
PMPro_FIC_VIES::verify($data); check(count($vies_requests)===2,'Repeated checks use a short cache');
foreach (['company'=>'Different Ltd','street'=>'2 Test Street','vat_number'=>'IE1234567FB','country'=>'FR'] as $key=>$value) {
    check(!PMPro_FIC_VIES::evidence_valid($evidence,array_replace($data,[$key=>$value])),'Evidence bound to '.$key);
}

foreach ([['valid'=>false,'expected'=>'vies_invalid'],['name'=>'Wrong Company','expected'=>'vies_identity'],['address'=>'Different address','expected'=>'vies_identity'],
    ['name'=>'---','address'=>'---','expected'=>'vies_identity'],['traderNameMatch'=>'INVALID','expected'=>'vies_identity']] as $changes) {
    $billing=eu_fixture(); $expected=$changes['expected']; unset($changes['expected']);
    $vies_responses=[vies_response('IT'),vies_response('IE',$changes)];
    error_is(PMPro_FIC_VIES::verify($data),$expected);
    check(count($vies_requests)===2,'Negative/identity results are not retried as technical outages');
    error_is(PMPro_FIC_VIES::verify($data),$expected); check(count($vies_requests)===2,'Repeated failure throttled for same identity');
}
$billing=eu_fixture();
$vies_responses=[vies_response('IT'),vies_response('IE',['name'=>'---','address'=>'---','traderNameMatch'=>'VALID','traderStreetMatch'=>'VALID','traderPostalCodeMatch'=>'VALID','traderCityMatch'=>'VALID'])];
check(is_array(PMPro_FIC_VIES::verify($data)),'Official approximate-match confirmations supported');
foreach ([['status'=>503,'body'=>'secret remote error'], ['status'=>200,'body'=>'not json'],vies_response('IE',['valid'=>'true']),vies_response('IE',['vatNumber'=>'OTHER']),vies_response('IE',['errorWrappers'=>[['error'=>'MS_UNAVAILABLE']]])] as $bad) {
    $billing=eu_fixture(); $vies_responses=[vies_response('IT'),$bad,$bad];
    $result=PMPro_FIC_VIES::verify($data); error_is($result,'vies_unavailable');
    check(count($vies_requests)===3 && !str_contains($result->get_error_message(),'secret'),'Exactly one technical retry and no raw error disclosure');
}
$billing=eu_fixture(); $vies_responses=[vies_response('IT'),['status'=>503,'body'=>''],vies_response()];
check(is_array(PMPro_FIC_VIES::verify($data)),'Technical retry can recover');
$billing=eu_fixture(); $vies_responses=[vies_response('IT',['valid'=>false])];
error_is(PMPro_FIC_VIES::verify($data),'vies_seller'); check(count($vies_requests)===1,'Invalid seller blocks customer exemption');

$billing=eu_fixture(); $order=save_eu_order($billing); (new FiscalPayPalGateway())->process($order);
check($order->total===100.0 && $paypal_plan->initial_payment===100.0 && $paypal_plan->billing_amount===100.0,'Real PayPal process receives no Italian VAT for verified B2B EU');
$snapshot=PMPro_FIC_Billing::snapshot($order->id);
check($snapshot['tax']['rule']===PMPro_FIC_VIES::RULE && $snapshot['tax']['nature']==='N2.1' && $snapshot['numeration']==='/P','Frozen rule, evidence and initial section');
check(count($vies_requests)===2,'Confirmation uses the same verified evidence');
$options['eu_enabled']='0'; $settings_store[PMPro_FIC_Checkout_Tax::OPTION]='0';
check(PMPro_FIC_Billing::snapshot($order->id)===$snapshot,'Historic EU data can be read with switches off');
$tampered=$snapshot; unset($tampered['tax']); $order_meta[$order->id][PMPro_FIC_Billing::META]=$tampered;
error_is(PMPro_FIC_Billing::snapshot($order->id),'tax_snapshot');
$order_meta[$order->id][PMPro_FIC_Billing::META]=$snapshot;

$billing=eu_fixture(); confirm_eu($billing); $_POST['fic_billing']['company']='Different Limited';
$vies_responses=[vies_response('IE',['name'=>'Different Limited'])];
check(!$billing->checkout_checks(true),'Identity change requires a new verified quote');
$billing=eu_fixture(); confirm_eu($billing); $pmpro_level->initial_payment=120;
check(!$billing->checkout_checks(true),'Price/discount change requires confirmation of a new total');
$billing=eu_fixture(); confirm_eu($billing); $options['document_prefix']='Changed';
check(!$billing->checkout_checks(true),'Configuration change invalidates quote confirmation');
$billing=eu_fixture(); confirm_eu($billing); $admin_id=99;
check(!$billing->checkout_checks(true),'Quote bound to checkout user');
$billing=eu_fixture(); confirm_eu($billing); $clock+=901; $vies_responses=[vies_response('IT'),vies_response()];
check(!$billing->checkout_checks(true),'Expired token requires a new confirmation');

$billing=eu_fixture(); $order=save_eu_order($billing); $snapshot=PMPro_FIC_Billing::snapshot($order->id);
[$service,$preview]=eu_invoice($snapshot);
check(is_array($preview),'EU order creates a preview');
$payload=$preview['payload']['data'];
check($payload['entity']['country_iso']==='IE' && $payload['entity']['country']==='Irlanda' && $payload['entity']['ei_code']==='XXXXXXX','FIC receives the actual country and foreign recipient code');
check($payload['items_list'][0]['vat']['id']===88 && str_contains($payload['notes'],'7-ter') && str_contains($payload['notes'],'inversione contabile'),'Dedicated N2.1 VAT ID and independent legal clause');
check($payload['subject']==='Subscription — livello #4' && $payload['numeration']==='/P' && !isset($payload['number']),'Commercial description preserved and progressives delegated to FIC');
check($payload['stamp_duty']===0 && $payload['e_invoice']===false,'Sandbox scope and requested zero stamp duty');
$post_responses=[response(['id'=>77,'number'=>1,'numeration'=>'/P','amount_gross'=>100],201)];
$created=$service->dispatch('create_order',['preview_id'=>$preview['preview_id']]);
check(!is_wp_error($created) && $created['document']['status']==='created' && posts()===1,'First EU invoice created once');
$service->dispatch('create_order',['preview_id'=>$preview['preview_id']]); check(posts()===1,'Duplicate submit cannot create a second invoice');

$billing=eu_fixture(); $order=save_eu_order($billing); $snapshot=PMPro_FIC_Billing::snapshot($order->id);
[$service,$preview]=eu_invoice($snapshot); $post_responses=[response(['id'=>78,'number'=>1,'numeration'=>'/TEST','amount_gross'=>100],201)];
$created=$service->dispatch('create_order',['preview_id'=>$preview['preview_id']]);
check($created['document']['status']==='created_mismatch' && posts()===1,'Unexpected remote section retains document and flags mismatch');
$service->dispatch('create_order',['preview_id'=>$preview['preview_id']]); check(posts()===1,'Section mismatch never causes a duplicate');

$billing=eu_fixture(); $order=save_eu_order($billing); $snapshot=PMPro_FIC_Billing::snapshot($order->id);
[$service,$preview]=eu_invoice($snapshot); $post_responses=[response(['error'=>['message'=>'Rejected']],422)];
error_is($service->dispatch('create_order',['preview_id'=>$preview['preview_id']]),'rejected');
$snapshot['numeration']='/TEST'; [$service,$retry]=eu_invoice($snapshot);
check($retry['payload']['data']['numeration']==='/P','Rejected attempt preserves originally selected section');

// Recurring authorization uses the same immutable policy as the existing renewal flow.
$billing=eu_fixture(); $order=save_eu_order($billing); $snapshot=PMPro_FIC_Billing::snapshot($order->id);
$snapshot['order_id']=42; $order_meta[42][PMPro_FIC_Billing::META]=$snapshot;
$orders[42]=array_replace($orders[42],['gateway'=>'paypal','subscription_transaction_id'=>'I-TEST12345678','total'=>'100.00','timestamp'=>time()]);
$order_meta[42][PMPro_FIC_Test_Orders::META]=['company_id'=>123,'document_id'=>77,'status'=>'created','numeration'=>'/P'];
// Payment verifier token is obtained from this minimal gateway substitute.
$config=['scope'=>'eu-test','company_id'=>123,'account_id'=>9];
$source=new MemberOrder(42);
$policy=['schema_version'=>1,'source_order_id'=>42,'user_id'=>10,'level_id'=>4,'company_id'=>123,'account_id'=>9,'effective_from'=>time()-60,'authorized_by'=>1,
    'subscription_id'=>'I-TEST12345678','source_payment_id'=>$source->payment_transaction_id,'scope'=>'eu-test','snapshot'=>$snapshot];
check(PMPro_FIC_Atomic_Store::insert(PMPro_FIC_Renewals::key($policy['subscription_id']),$policy),'Renewal policy persisted through real atomic store');
check(PMPro_FIC_EU_Renewals::start($policy)===true && count($events)===1,'VIES monitor scheduled');
check(PMPro_FIC_EU_Renewals::start($policy)===true && count($events)===1,'Monitor scheduling idempotent');
$orders[44]=array_replace($orders[42],['id'=>44,'payment_transaction_id'=>'RENEWAL000001']);
$renewal=new MemberOrder(44);
check(PMPro_FIC_Renewals::capture($renewal,$config)===true,'Renewal snapshot captures pre-charge evidence without HTTP');
$copy=PMPro_FIC_Billing::snapshot(44);
check($copy['numeration']==='/R' && $copy['renewal_vies']['vat_number']==='IE1234567FA','Renewal section and separate VIES evidence frozen');
$payment=['payment_id'=>'RENEWAL000001','paid_at'=>gmdate('c')];
check(PMPro_FIC_Renewals::guard($renewal,$config,$payment)===true,'Fresh pre-charge evidence permits normal renewal');
$bad=$copy; $bad['renewal_vies']['checked_at']=time()-86401;
error_is(PMPro_FIC_EU_Renewals::guard($bad,$payment),'vies_renewal_review');
$bad=$copy; $bad['renewal_vies']['checked_at']=time()+1;
error_is(PMPro_FIC_EU_Renewals::guard($bad,$payment),'vies_renewal_review');
$bad=$copy; $bad['renewal_vies']=null;
error_is(PMPro_FIC_EU_Renewals::guard($bad,$payment),'vies_renewal_review');
unset($events[PMPro_FIC_EU_Renewals::HOOK . ':["I-TEST12345678"]']);
$vies_responses=[vies_response('IT'),vies_response()];
check(is_array(PMPro_FIC_EU_Renewals::check($policy['subscription_id'])) && count($events)===1,'Scheduled check refreshes seller/customer and schedules next pass');
check(str_contains(PMPro_FIC_EU_Renewals::status($policy),'valido'),'Admin can inspect VIES status');
$vies_responses=[vies_response('IT'),vies_response('IE',['valid'=>false])];
PMPro_FIC_EU_Renewals::check($policy['subscription_id']);
check(PMPro_FIC_EU_Renewals::evidence($policy)===null && str_contains(PMPro_FIC_EU_Renewals::status($policy),'non sono sospesi'),'Negative monitoring result blocks future invoice evidence and explains PayPal limitation');
check(PMPro_FIC_Billing::snapshot(44)===$copy,'Subsequent VIES changes never rewrite a past renewal');
$orders[45]=array_replace($orders[42],['id'=>45,'payment_transaction_id'=>'RENEWAL000002']);
PMPro_FIC_Renewals::capture(new MemberOrder(45),$config);
error_is(PMPro_FIC_Renewals::guard(new MemberOrder(45),$config),'vies_renewal_review');
$admin=false; error_is(PMPro_FIC_EU_Renewals::check($policy['subscription_id']),'forbidden'); $admin=true;

// Run the shared automatic document path on a paid renewal with /R.
$settings_store[PMPro_FIC_Automation::CONFIG]=$config;
$responses=[response([['id'=>9,'name'=>'PayPal']]),response(['id'=>88,'value'=>0,'ei_type'=>'2.1'])];
$totals_responses=[response(['amount_net'=>100,'amount_vat'=>0,'amount_gross'=>100,'amount_due'=>100])];
$post_responses=[response(['id'=>100,'number'=>1,'numeration'=>'/R','amount_gross'=>100],201)];
$service=new PMPro_FIC_Test_Orders(fn()=>eu_context());
$result=$service->automate(44,eu_context(),9,fn()=>true);
check(is_array($result) && $result['document']['numeration']==='/R' && $result['document']['status']==='created','Automatic recurring invoice uses verified payment, zero VAT and /R');
$service->automate(44,eu_context(),9,fn()=>true); check(posts()===1,'Automatic renewal retries never duplicate');

// Settings select a specific, server-read N2.1 VAT ID and preserve ordinary 22% separately.
$billing=eu_fixture();
$responses=[response(['companies'=>[['id'=>123,'name'=>'Test']]]),response([
    ['id'=>0,'value'=>22,'description'=>'IVA 22'],['id'=>88,'value'=>0,'description'=>'Art. 7-ter','ei_type'=>'2.1'],
    ['id'=>89,'value'=>0,'description'=>'Generic zero'],['id'=>90,'value'=>0,'description'=>'Wrong nature','ei_type'=>'N2.2'],
    ['id'=>91,'value'=>0,'description'=>'Disabled N2.1','ei_type'=>'N2.1','is_disabled'=>true]])];
// Reproduce the API contract: basic lists omit fiscal nature.
$on_fic_request = static function ($url) {
    if (parse_url($url, PHP_URL_PATH) !== '/c/123/info/vat_types') return;
    parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
    if (($query['fieldset'] ?? 'basic') === 'detailed') return;
    $body = json_decode($GLOBALS['responses'][0]['body'], true);
    foreach ($body['data'] as &$vat) unset($vat['ei_type']);
    unset($vat);
    $GLOBALS['responses'][0]['body'] = json_encode($body);
};
$plugin->test_connection();
unset($on_fic_request);
ob_start(); $plugin->render_field(['key'=>'eu_vat_id']); $eu_select = ob_get_clean();
check(str_contains($eu_select, 'value="88"') && str_contains($eu_select, 'Art. 7-ter — N2.1'), 'Detailed API response populates B2B EU selector');
foreach (['0','89','90','91'] as $excluded) check(!str_contains($eu_select, 'value="'.$excluded.'"'), 'EU selector excludes ordinary, generic zero, wrong nature and disabled rates: '.$excluded);
$input=['company_id'=>'123','vat_id'=>'0','seller_vat'=>'IT12345678903','eu_vat_id'=>'88','eu_enabled'=>'1','numbering'=>'split'];
$options=$plugin->sanitize_options($input);
check($options['eu_enabled']==='1' && $options['eu_vat_id']==='88' && $options['numbering']==='split','Admin can enable verified EU configuration and /P /R');
check($plugin->order_context()['eu_vat']['ei_type']==='N2.1' && $plugin->order_context()['vat']['value']===22.0,'Context carries both fiscal rates');
foreach (['89','90','999'] as $id) {
    $next=$plugin->sanitize_options(array_replace($input,['eu_vat_id'=>$id]));
    check($next['eu_enabled']==='0','Unknown/incorrect-nature VAT cannot activate EU flow');
}
$next=$plugin->sanitize_options(array_replace($input,['seller_vat'=>'IT12345678901']));
check($next['eu_enabled']==='0','Invalid seller checksum cannot enable EU checkout');
$settings_store['pmpro_gateway_environment']='live';
$next=$plugin->sanitize_options($input); check($next['eu_enabled']==='0','Live EU activation not permitted');
$settings_store['pmpro_gateway_environment']='sandbox';
$before=$options; $admin=false; check($plugin->sanitize_options($input)==$before,'Non-admin cannot alter EU settings'); $admin=true;

if (in_array('--preview',$argv,true)) {
    $billing=eu_fixture(); confirm_eu($billing);
    $dir=dirname(__DIR__,3).'/artifacts/fic-checkout-0.10.0'; if (!is_dir($dir)) mkdir($dir,0775,true);
    $css=file_get_contents(dirname(__DIR__).'/assets/billing-checkout.css');
    $js=file_get_contents(dirname(__DIR__).'/assets/billing-checkout.js');
    $html='<!doctype html><html lang="it"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Collaudo VIES B2B UE</title><style>body{font:16px system-ui;margin:20px}main{max-width:760px;margin:auto}input,select{padding:8px}'.$css.'</style><main><h1>Abbonamento Professional</h1><p>'.apply_filters('pmpro_level_cost_text','100 € ogni mese.',$pmpro_level,true,false).'</p><form>'.render_billing($billing).'<button>Conferma e continua con PayPal</button></form></main><script>'.$js.'</script></html>';
    file_put_contents($dir.'/checkout.html',$html);
}

echo "PASS: {$checks} VIES/B2B EU and numbering checks; HTTP, WordPress and cron simulated; no real payments, documents or emails.\n";
