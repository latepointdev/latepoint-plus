<?php
// Refunds from LatePoint's "Issue a Refund" button: Airwallex payments and gift card payments.
require __DIR__.'/stubs2.php';
define('LATEPOINT_ORDER_STATUS_CANCELLED','cancelled');
class WP_Error {} function is_wp_error($x){ return false; }
function esc_html($s){ return $s; }
class OsSettingsHelper { static function get_settings_value($k,$d=''){ return $GLOBALS['__opt'][$k] ?? $d; } static function is_on($k){ return false; } }
class OsPaymentsHelper { static $enabled=true; static function is_payment_processor_enabled($c){ return self::$enabled; } }
class OsAirwallexApiHelper { static $result=['id'=>'rfd_1','status'=>'RECEIVED']; static $calls=[]; static function currency_decimals($c){ return 2; }
  static function create_refund($pi,$amount,$cur){ self::$calls[]=[$pi,$amount,$cur]; return self::$result; } }
class OsTransactionRefundModel { public static $saved=[]; public $transaction_id,$amount,$token; function save(){ self::$saved[]=clone $this; return true; } function get_error_messages(){ return []; } }
class OsTransactionModel { public $id=7,$processor,$amount='50.0000',$token='pi_abc',$order_id=900,$customer_id=5,$refunded=0,$can=true;
  function can_refund(){ return $this->can; } function get_total_refunded_amount(){ return $this->refunded; } }
class OsOrderModel { public $id,$confirmation_code='ABC123'; function __construct($id=false){ $this->id=$id; } }
class OsAuthHelper{ static function get_logged_in_customer_id(){ return 0; } }
class OsGiftCardsHelperStub {}
require __DIR__.'/../lib/modules/airwallex/helpers/airwallex_payment_helper.php';
$pass=0;$fail=0; function check($n,$c){ global $pass,$fail; if($c){$pass++;echo "  ok   $n\n";}else{$fail++;echo "  FAIL $n\n";} }
function thrown($f){ try{ $f(); return false; }catch(Exception $e){ return $e->getMessage(); } }
$GLOBALS['__opt']['currency_iso_code']='gbp';

echo "1. Airwallex: when the refund button shows\n";
$t=new OsTransactionModel(); $t->processor='airwallex';
check('airwallex payment, processor on', OsAirwallexPaymentHelper::transaction_is_refund_available(false,$t)===true);
OsPaymentsHelper::$enabled=false; check('processor switched off: untouched', OsAirwallexPaymentHelper::transaction_is_refund_available(false,$t)===false);
OsPaymentsHelper::$enabled=true;
$s=new OsTransactionModel(); $s->processor='stripe'; check('other processors untouched', OsAirwallexPaymentHelper::transaction_is_refund_available(false,$s)===false && OsAirwallexPaymentHelper::transaction_is_refund_available(true,$s)===true);

echo "2. Airwallex: refunding\n";
$r=OsAirwallexPaymentHelper::process_refund(false,$t,'20.00');
check('refund recorded with the Airwallex id', $r instanceof OsTransactionRefundModel && $r->token==='rfd_1' && (float)$r->amount===20.0 && $r->transaction_id===7);
check('Airwallex was asked for the payment id, amount and store currency', OsAirwallexApiHelper::$calls[0]===['pi_abc',20.0,'GBP'] || OsAirwallexApiHelper::$calls[0]===['pi_abc',20.0,'gbp']);
$t->refunded=20; OsAirwallexApiHelper::$calls=[];
$r=OsAirwallexPaymentHelper::process_refund(false,$t,null);
check('no amount = whatever is left', (float)$r->amount===30.0 && OsAirwallexApiHelper::$calls[0][1]===30.0);
$t->refunded=0;
check('more than was paid is refused', thrown(fn()=>OsAirwallexPaymentHelper::process_refund(false,$t,'50.01'))==='Invalid Refund Amount');
check('more than is left is refused', (function() use($t){ $t->refunded=45; $m=thrown(fn()=>OsAirwallexPaymentHelper::process_refund(false,$t,'10')); $t->refunded=0; return $m; })()==='Invalid Refund Amount');
check('zero / negative falls back to what is left, never to a negative', (function() use($t){ OsAirwallexApiHelper::$calls=[]; OsAirwallexPaymentHelper::process_refund(false,$t,-5); return OsAirwallexApiHelper::$calls[0][1]; })()===50.0);
$t->can=false; check('already fully refunded is refused', thrown(fn()=>OsAirwallexPaymentHelper::process_refund(false,$t,'5'))==='Invalid Transaction'); $t->can=true;
OsAirwallexApiHelper::$result=false; $n=count(OsTransactionRefundModel::$saved);
check('Airwallex refuses: error, nothing recorded', strpos((string)thrown(fn()=>OsAirwallexPaymentHelper::process_refund(false,$t,'5')),'Airwallex could not refund')===0 && count(OsTransactionRefundModel::$saved)===$n);
OsAirwallexApiHelper::$result=['id'=>'rfd_1'];
check('not an Airwallex payment: passed through', OsAirwallexPaymentHelper::process_refund('keep',$s,'5')==='keep');

echo "\n$pass passed, $fail failed\n"; exit($fail?1:0);
