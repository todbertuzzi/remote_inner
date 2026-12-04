<?php
/** Run: php plugins/fatture-in-cloud-sync/tests/checkout-tax.php [--preview] */
define('PMPRO_FIC_BILLING_BOOTSTRAP', true);
require __DIR__ . '/billing-checkout.php';
require __DIR__ . '/fixtures/pmpro-paypal-tax.php';

class FiscalMemberOrder extends MemberOrder {
    use UpstreamPMProTax;
    public function getMembershipLevelAtCheckout() { return $this->membership_level; }
    public function saveOrder() {
        parent::saveOrder();
        foreach ($GLOBALS['hooks']['pmpro_added_order'] ?? [] as $callback) $callback($this);
        return $this;
    }
}
class FiscalPayPalGateway {
    use UpstreamPayPalProcess;
    public static function get_or_create_plan($level, $currency) { $GLOBALS['paypal_plan'] = clone $level; return 'P-FISCALTEST'; }
}
class PMPro_PayPal_API {
    public function get_access_token() { return 'fake-sandbox-token'; }
    public function create_subscription($args) { $GLOBALS['paypal_subscription'] = $args; return new WP_Error('test_boundary', 'Stopped before network'); }
    public function create_order($args) { $GLOBALS['paypal_purchase'] = $args; return new WP_Error('test_boundary', 'Stopped before network'); }
}
function pmpro_round_price($v) { return round((float) $v, 2); }
function pmpro_round_price_as_string($v) { return number_format((float) $v, 2, '.', ''); }
function pmpro_isLevelRecurring($level) { return (float) $level->billing_amount > 0; }
function pmpro_save_checkout_data_to_order($order) {}
function pmpro_calculate_profile_start_date($order, $format) { return '2026-11-26T12:00:00Z'; }
function get_bloginfo($key) { return 'Fiscal checkout test'; }
function pmpro_url($page) { return 'https://example.test/' . $page; }
function add_query_arg($key, $value, $url) { return $url . '?' . $key . '=' . $value; }
function pmpro_is_checkout() { return $GLOBALS['is_checkout'] ?? true; }
function doing_action($hook) { return ($GLOBALS['current_action'] ?? '') === $hook; }

function tax_fixture($enabled = true, $initial = 100, $recurring = 100) {
    $GLOBALS['hooks'] = $GLOBALS['filters'] = $GLOBALS['filter_callbacks'] = $GLOBALS['filter_values'] = [];
    $GLOBALS['execute_filters'] = true;
    $GLOBALS['is_checkout'] = true; $GLOBALS['current_action'] = '';
    $_REQUEST=[];
    $billing = billing_fixture();
    $GLOBALS['gateway'] = 'paypal';
    $GLOBALS['pmpro_countries'] = ['IT'=>'Italia', 'IE'=>'Irlanda', 'CH'=>'Svizzera', 'FR'=>'Francia', 'US'=>'Stati Uniti'];
    $GLOBALS['settings_store'] = [PMPro_FIC_Checkout_Tax::OPTION=>$enabled ? '1' : '0', 'pmpro_gateway'=>'paypal', 'pmpro_gateway_environment'=>'sandbox'];
    $GLOBALS['pmpro_level'] = (object) ['id'=>4, 'name'=>'Professional', 'initial_payment'=>$initial, 'billing_amount'=>$recurring,
        'trial_amount'=>0, 'trial_limit'=>0, 'cycle_number'=>1, 'cycle_period'=>'Month'];
    unset($GLOBALS['paypal_plan'], $GLOBALS['paypal_purchase'], $GLOBALS['paypal_subscription']);
    return $billing;
}
function fiscal_order($billing, $data = null) {
    checkout_post($data ?? private_data());
    check($billing->checkout_checks(true), 'Fiscal checkout validates before order creation');
    $order = new FiscalMemberOrder();
    $order->gateway = 'paypal'; $order->membership_level = clone $GLOBALS['pmpro_level'];
    // The same calculations as PMPro 3.8.9 preheaders/checkout.php, before pmpro_checkout_order.
    $order->subtotal = pmpro_round_price($GLOBALS['pmpro_level']->initial_payment);
    $order->tax = pmpro_round_price($order->getTaxForPrice($order->subtotal));
    $order->total = pmpro_round_price($order->subtotal + $order->tax);
    return $billing->attach_order($order);
}
function expect_stop(callable $fn, string $message) {
    try { $fn(); throw new RuntimeException('Expected payment stop: ' . $message); }
    catch (BillingStorageFailure $e) { check(true, $message); }
}

if (defined('PMPRO_FIC_TAX_BOOTSTRAP')) return;

$billing = tax_fixture(false);
$order = fiscal_order($billing);
check($order->tax === 0.0 && $order->total === 100.0, 'Upgrade leaves existing price semantics unchanged until opt-in');
$order->saveOrder();
check(!isset(PMPro_FIC_Billing::snapshot($order->id)['tax']), 'Legacy mode stores no fabricated fiscal rule');

$billing = tax_fixture();
$order = fiscal_order($billing);
check($order->subtotal === 100.0 && $order->tax === 22.0 && $order->total === 122.0, 'Italian private pays net 100 + VAT 22 = 122');
(new FiscalPayPalGateway())->process($order);
check($paypal_plan->initial_payment === 122.0 && $paypal_plan->billing_amount === 122.0, 'Actual PayPal 1.1.4 process passes gross initial and recurring amounts to plan creation');
check(isset($paypal_subscription) && !isset($paypal_purchase), 'Recurring path reaches the substituted subscription boundary');
$saved = PMPro_FIC_Billing::snapshot($order->id);
check($saved['tax']['initial'] === ['net_cents'=>10000,'vat_cents'=>2200,'gross_cents'=>12200], 'Frozen initial net, VAT and gross cents');
check($saved['tax']['recurring'] === $saved['tax']['initial'] && $saved['tax']['rule'] === 'it_standard_22_v1', 'Rule and recurring amounts are persisted');
check($saved['data']['country'] === 'IT' && $saved['tax']['stamp_duty_cents'] === 0, 'Italian rule and zero stamp duty recorded');
$settings_store[PMPro_FIC_Checkout_Tax::OPTION] = '0'; $pmpro_level->initial_payment = 500;
check($order->getTaxForPrice(100) === 22.0, 'Saved checkout keeps its rule after disabling or repricing the plan');
check(PMPro_FIC_Billing::snapshot($order->id) === $saved, 'Reading or calculating tax does not rewrite the original snapshot');
expect_stop(fn() => $order->getTaxForPrice(500), 'Changed gateway price cannot use the saved rule');
$legacy = new FiscalMemberOrder(42); $legacy->gateway='paypal';
check($legacy->getTaxForPrice(100) === 0.0, 'Unmarked historical orders do not inherit the new rule');
$copy = $saved; $copy['order_id'] = 99; $copy['origin'] = 'renewal';
$order_meta[99][PMPro_FIC_Billing::META] = $copy;
$renewal = new FiscalMemberOrder(); $renewal->id=99; $renewal->gateway='paypal'; $renewal->total=122;
check(PMPro_FIC_Checkout_Tax::order_amounts($renewal, $copy)['gross_cents'] === 12200, 'Renewal uses the original recurring amount');
$renewal->total=100;
error_is(PMPro_FIC_Checkout_Tax::order_amounts($renewal, $copy), 'tax_order_mismatch');

$billing = tax_fixture(true, 50, 100);
$order = fiscal_order($billing, business_data());
(new FiscalPayPalGateway())->process($order);
check($order->total===61.0 && $paypal_plan->initial_payment===61.0 && $paypal_plan->billing_amount===122.0, 'Discounted initial payment and full recurring payment remain distinct');
check(PMPro_FIC_Billing::snapshot($order->id)['data']['customer_type']==='business', 'Italian business uses the same 22% rule');
$copy=PMPro_FIC_Billing::snapshot($order->id); $copy['origin']='renewal';
$order->total=122;
check(PMPro_FIC_Checkout_Tax::order_amounts($order,$copy)['net_cents']===10000, 'Renewal invoice uses recurring price instead of discounted initial price');

$billing = tax_fixture(true, 19.99, 0);
$order = fiscal_order($billing);
(new FiscalPayPalGateway())->process($order);
check($order->tax===4.4 && $order->total===24.39 && $paypal_purchase['purchase_units'][0]['amount']['value']==='24.39', 'Actual one-time gateway path uses rounded VAT and correct capture total');
check(!isset($paypal_plan), 'One-time checkout creates no recurring plan');

foreach ([[-1], ['NaN'], [INF], [[]], [100000000]] as [$value]) error_is(PMPro_FIC_Checkout_Tax::amounts($value),'tax_amount');
foreach ([[0,0,0],[0.01,0,1],[0.03,1,4],[99.99,2200,12199],[100,2200,12200]] as [$net,$vat,$gross]) {
    $a=PMPro_FIC_Checkout_Tax::amounts($net);
    check($a['vat_cents']===$vat && $a['gross_cents']===$gross,'Correct fiscal cent rounding for '.$net);
}

$billing = tax_fixture();
$tax = new PMPro_FIC_Checkout_Tax();
$admin=false; check($tax->sanitize('0')==='1','Non-admin cannot disable the fiscal switch'); $admin=true;
check($tax->sanitize('0')==='0' && $tax->sanitize('1')==='1','Admin can select either explicit mode');
check($tax->sanitize(['1'])==='1' && in_array('tax_setting',$errors,true),'Malformed option preserves current mode');
$settings_store['pmpro_gateway_environment']='live';
check($tax->sanitize('1')==='1' && in_array('tax_environment',$errors,true),'Live cannot enable the mode');
checkout_post(private_data()); check(!$billing->checkout_checks(true),'Changing to Live blocks a new fiscal checkout');
$settings_store['pmpro_gateway_environment']='sandbox'; $pmpro_currency='USD';
check(!$billing->checkout_checks(true),'Non-EUR checkout blocked'); $pmpro_currency='EUR';
$settings_store['pmpro_tax_rate']='0.22';
check(!$billing->checkout_checks(true),'Native PMPro tax must be resolved before activation');
$settings_store['pmpro_tax_rate']=0; $gateway='stripe';
check(!$billing->checkout_checks(true),'Alternate gateway cannot bypass the fiscal path');

$billing=tax_fixture(); $pmpro_level->trial_limit=2;
checkout_post(private_data()); check(!$billing->checkout_checks(true),'Unsupported trial cannot be charged as a standard plan');
$pmpro_level->trial_limit=0; $pmpro_level->initial_payment=0;
check(!$billing->checkout_checks(true),'Deferred initial collection stays outside the immediate-payment test');
$pmpro_level->billing_amount=0; $_POST=[];
check($billing->checkout_checks(true) && render_billing($billing)==='','Free Welcome needs no tax fields or payment');

$billing=tax_fixture();
foreach ([['IE','business','billing_eu_assisted'],['FR','private','billing_foreign_assisted'],['CH','private','billing_foreign_assisted'],['US','business','billing_foreign_assisted'],['ZZ','business','billing_country']] as [$country,$type,$code]) {
    $data=$type==='business'?business_data():private_data(); $data['country']=$country; $data['zip']='foreign'; $data['province']='';
    error_is(PMPro_FIC_Billing::validate($data),$code);
    checkout_post($data); check(!$billing->checkout_checks(true),'Foreign checkout stopped before payment without imposing Italian address format');
}
checkout_post(array_merge(business_data(),['country'=>'IE']));
$html=render_billing($billing);
check(str_contains($html,'value="IE" selected') && str_contains($html,'value="CH"'),'Country selection retained after form error');
check(str_contains($html,'data-fic-assisted') && !str_contains($html,'data-fic-assisted role="status" aria-live="polite" hidden'),'Assisted path visible on server-rendered foreign response');
check(str_contains($html,'data-fic-tax-optional'),'JavaScript labels are supplied through translated PHP attributes');
checkout_post(array_merge(private_data(),['country'=>'<bad>']));
check(str_contains(render_billing($billing),'<option value="" selected>'),'Invalid posted country is not silently displayed as Italy');

$billing=tax_fixture();
$order=fiscal_order($billing);
add_filter('pmpro_tax',fn($value)=>$value+1,100,3);
expect_stop(fn()=>$order->getTaxForPrice(100),'Later third-party filter cannot change gateway tax silently');
$billing=tax_fixture();
add_filter('pmpro_tax',fn($value)=>10,20,3);
expect_stop(fn()=>fiscal_order($billing),'Conflicting earlier tax is detected');
$billing=tax_fixture();
add_filter('pmpro_tax',fn($value)=>22,20,3);
$order=fiscal_order($billing);
check($order->tax===22.0,'An identical earlier tax is replaced without doubling');
$order->total=123;
expect_stop(fn()=>$order->saveOrder(),'A later checkout modification is caught before the gateway request');

$billing=tax_fixture(); $order=fiscal_order($billing); $fail_billing_storage=true;
expect_stop(fn()=>(new FiscalPayPalGateway())->process($order),'Missing fiscal storage stops the real gateway before plan creation');
check(!isset($paypal_plan) && !isset($paypal_subscription),'No payment boundary reached after storage failure');

$billing=tax_fixture(); $order=fiscal_order($billing); $order->saveOrder();
$original=PMPro_FIC_Billing::snapshot($order->id);
foreach (['rate_basis_points'=>0,'rule'=>'foreign_zero','currency'=>'USD','stamp_duty_cents'=>200,'level_id'=>5,'initial'=>['net_cents'=>10000,'vat_cents'=>0,'gross_cents'=>10000]] as $key=>$value) {
    $order_meta[$order->id][PMPro_FIC_Billing::META]=$original;
    $order_meta[$order->id][PMPro_FIC_Billing::META]['tax'][$key]=$value;
    error_is(PMPro_FIC_Billing::snapshot($order->id),'tax_snapshot');
    expect_stop(fn()=>$order->getTaxForPrice(100),'Corrupt fiscal snapshot never falls back to VAT zero');
}
$order_meta[$order->id][PMPro_FIC_Billing::META]=$original;
$order->user_id=99; expect_stop(fn()=>$order->getTaxForPrice(100),'Stored rule is bound to its owner'); $order->user_id=10;
$order->gateway_environment='live'; expect_stop(fn()=>$order->getTaxForPrice(100),'Sandbox rule cannot be reused for a Live order');

$billing=tax_fixture(); $order=fiscal_order($billing); $order->saveOrder();
$pmpro_review=$order; $admin_id=10; $_POST=['fic_billing'=>business_data()];
check($billing->checkout_checks(true),'Payment return reads persisted fiscal snapshot');
$saved=PMPro_FIC_Billing::snapshot($order->id);
check($saved['data']['customer_type']==='private' && $saved['tax']['initial']['gross_cents']===12200,'Return POST cannot replace identity or amounts');

// Document generation must match the original split, in manual mode as well as the worker.
$billing=tax_fixture(); $order=fiscal_order($billing); $order->status='token'; $order->saveOrder();
$orders[42]=$orders[$order->id]; $orders[42]['id']=42; $orders[42]['status']='success'; $orders[42]['gateway']='paypalexpress';
$snapshot=PMPro_FIC_Billing::snapshot($order->id); $snapshot['order_id']=42; $order_meta[42][PMPro_FIC_Billing::META]=$snapshot;
$service=new PMPro_FIC_Test_Orders([$plugin,'order_context']);
$preview=preview($service);
check(is_array($preview) && $preview['net']==100 && $preview['vat']==22 && $preview['gross']==122,'Document retains net/VAT/gross captured before payment');
check($preview['payload']['data']['numeration']==='/TEST' && $preview['payload']['data']['e_invoice']===false,'This increment keeps test numbering and non-electronic documents');
$orders[42]['total']='100.00';
error_is(preview($service),'tax_order_mismatch');
$orders[42]['total']='122.00';
$totals_responses=[response(['amount_net'=>101,'amount_vat'=>21,'amount_gross'=>122,'amount_due'=>122])];
error_is(preview($service),'tax_totals_mismatch');
save_vat('5');
error_is(preview($service),'tax_vat_mismatch');

$billing=tax_fixture(true,50,100);
$summary=apply_filters('pmpro_level_cost_text','Prezzo piano.', $pmpro_level,true,false);
check(str_contains($summary,'61,00') && str_contains($summary,'122,00') && str_contains($summary,'22%'),'Price display includes both initial and recurring gross totals');
$pmpro_level->initial_payment=20;
check(str_contains(apply_filters('pmpro_level_cost_text','Codice applicato.',$pmpro_level,true,false),'24,40'),'PMPro discount refresh recalculates the gross summary');
$plain=apply_filters('pmpro_level_cost_text','Prezzo piano.',$pmpro_level,false,false);
check(!str_contains($plain,'<span'),'Plain-text price contexts remain plain text');
$GLOBALS['is_checkout']=false;
check(apply_filters('pmpro_level_cost_text','Vecchio abbonamento.',$pmpro_level,true,false)==='Vecchio abbonamento.','Historic account and catalog displays are not repriced');
$GLOBALS['current_action']='init'; $_REQUEST['action']='applydiscountcode';
check(str_contains(apply_filters('pmpro_level_cost_text','Sconto.',$pmpro_level,true,false),'24,40'),'Anonymous discount AJAX receives the updated fiscal summary');

if (in_array('--preview',$argv,true)) {
    $billing=tax_fixture(); checkout_post(private_data());
    $dir=dirname(__DIR__,3).'/artifacts/fic-checkout-0.9.0'; if(!is_dir($dir)) mkdir($dir,0775,true);
    $css=file_get_contents(dirname(__DIR__).'/assets/billing-checkout.css');
    $js=file_get_contents(dirname(__DIR__).'/assets/billing-checkout.js');
    $html='<!doctype html><html lang="it"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Collaudo IVA</title><style>body{font:16px system-ui;margin:20px}main{max-width:760px;margin:auto}input,select{padding:8px}'.$css.'</style><main><h1>Abbonamento Professional</h1><p>'.apply_filters('pmpro_level_cost_text','100 € ogni mese.',$pmpro_level,true,false).'</p><form>'.render_billing($billing).'<button>Continua con PayPal</button></form></main><script>'.$js.'</script></html>';
    file_put_contents($dir.'/checkout.html',$html);
}
echo "PASS: {$checks} fiscal checkout checks; real PMPro tax and PayPal 1.1.4 process methods, simulated WordPress/storage/API.\n";
