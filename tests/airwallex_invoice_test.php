<?php
// Airwallex: checking a payment made on LatePoint's invoice payment form.
require __DIR__.'/stubs2.php';
define('LATEPOINT_STATUS_SUCCESS','success'); 
define('LATEPOINT_TRANSACTION_KIND_CAPTURE','capture');
class OsSettingsHelper { static function get_settings_value($k,$d=''){ return $GLOBALS['__opt'][$k] ?? $d; } static function is_on($k){ return false; } }
class OsAirwallexApiHelper { static $pi=null; static function get_payment_intent($id){ return self::$pi; } static function currency_decimals($c){ return in_array($c,['JPY','KRW'])?0:2; } }
class OsPaymentsHelper { static $handles=true; static function should_processor_handle_payment_for_transaction_intent($p,$t){ return self::$handles; } }
class OsTransactionIntentModel { public $intent_key='ti_key_1',$charge_amount='50.0000',$errors=[],$token='pi_good_123456';
  function get_payment_data_value($k){ return $k==='token'?$this->token:''; } function add_error($k,$m){ $this->errors[]=$m; } }
require __DIR__.'/../lib/modules/airwallex/helpers/airwallex_payment_helper.php';
global $pass,$fail; $pass=0;$fail=0;
function check($n,$c){ global $pass,$fail; if($c){$pass++;echo "  ok   $n\n";}else{$fail++;echo "  FAIL $n\n";} }
function good($o=[]){ return array_merge(['status'=>'SUCCEEDED','currency'=>'USD','amount'=>50,'metadata'=>['transaction_intent_key'=>'ti_key_1']],$o); }
$GLOBALS['__opt']['currency_iso_code']='usd';
$run=function($pi,$ti=null){ OsAirwallexApiHelper::$pi=$pi; $ti=$ti?:new OsTransactionIntentModel(); $r=OsAirwallexPaymentHelper::process_payment_for_transaction_intent([], $ti); return [$r,$ti]; };

echo "1. a good payment is accepted\n";
[$r]=$run(good());
check('success', $r['status']==='success' && $r['charge_id']==='pi_good_123456' && $r['processor']==='airwallex' && $r['kind']==='capture');
[$r]=$run(good(['captured_amount'=>50]));
check('captured amount is used when present', $r['status']==='success');

echo "2. everything else is refused\n";
foreach([
  'not succeeded'=>good(['status'=>'REQUIRES_PAYMENT_METHOD']),
  'cancelled'=>good(['status'=>'CANCELLED']),
  'other transaction intent'=>good(['metadata'=>['transaction_intent_key'=>'someone_else']]),
  'no reference'=>good(['metadata'=>[]]),
  'order intent reference only'=>good(['metadata'=>['order_intent_key'=>'ti_key_1']]),
  'other currency'=>good(['currency'=>'JPY']),
  'less money'=>good(['amount'=>5]),
  'more money'=>good(['amount'=>500]),
  'nothing found'=>null,
] as $label=>$pi){ [$r,$ti]=$run($pi); check($label, $r['status']==='error' && count($ti->errors)===1); }
$bad=new OsTransactionIntentModel(); $bad->token='x';
[$r]=$run(good(),$bad); check('malformed payment intent id', $r['status']==='error');
$bad=new OsTransactionIntentModel(); $bad->token='';
[$r]=$run(good(),$bad); check('no payment intent id', $r['status']==='error');
$tiempty=new OsTransactionIntentModel(); $tiempty->intent_key='';
[$r]=$run(good(['metadata'=>['transaction_intent_key'=>'']]),$tiempty); check('empty key never matches an empty reference', $r['status']==='error');

echo "3. not ours / already refused\n";
OsPaymentsHelper::$handles=false; [$r]=$run(good());
check('other processor untouched', $r===[]);
OsPaymentsHelper::$handles=true;
$prev=['status'=>'error','message'=>'nope']; OsAirwallexApiHelper::$pi=good();
check('an earlier refusal stays', OsAirwallexPaymentHelper::process_payment_for_transaction_intent($prev,new OsTransactionIntentModel())===$prev);

echo "4. zero-decimal currency\n";
$GLOBALS['__opt']['currency_iso_code']='jpy';
$ti=new OsTransactionIntentModel(); $ti->charge_amount='5000.0000';
[$r]=$run(good(['currency'=>'JPY','amount'=>5000]),$ti); check('JPY exact amount accepted', $r['status']==='success');
[$r]=$run(good(['currency'=>'JPY','amount'=>4999]),$ti); check('JPY off by one refused', $r['status']==='error');

echo "\n$pass passed, $fail failed\n"; exit($fail?1:0);
