<?php
// Refunding a gift card payment from LatePoint's "Issue a Refund" button puts the money back on the card.
require __DIR__.'/stubs2.php';
define('LATEPOINT_ORDER_STATUS_CANCELLED','cancelled');
function esc_html($s){ return $s; }
class WP_Error {} function is_wp_error($x){ return false; }
class OsAuthHelper { static function get_logged_in_customer_id(){ return 0; } }
class OsStepsHelper{} class OsCartsHelper{} class OsOrdersHelper{} class OsStoreCreditHelper{ static function sync_order($o){} }
class OsOrderModel { public $id,$confirmation_code='ABC123',$customer_id=5,$status='open'; function __construct($id=false){ $this->id=$id; } }
class OsTransactionRefundModel { public static $saved=[]; public $transaction_id,$amount,$token; function save(){ self::$saved[]=clone $this; return true; } function get_error_messages(){ return []; } }
class OsTransactionModel { public $id=7,$processor='gift_card',$amount,$token,$order_id=900,$customer_id=5,$refunded=0,$can=true;
  function can_refund(){ return $this->can; } function get_total_refunded_amount(){ return $this->refunded; } }
$base=__DIR__.'/../lib/modules/gift-cards/';
foreach(['models/gift_card_model','models/gift_card_transaction_model','models/gift_card_offer_model','models/gift_card_purchase_model','helpers/gift_cards_helper','helpers/gift_cards_feature_helper'] as $f) require $base.$f.'.php';
global $wpdb; $pass=0;$fail=0;
function check($n,$c){ global $pass,$fail; if($c){$pass++;echo "  ok   $n\n";}else{$fail++;echo "  FAIL $n\n";} }
function thrown($f){ try{ $f(); return false; }catch(Exception $e){ return $e->getMessage(); } }
function bal($id){ global $wpdb; return (float)$wpdb->get_var("SELECT current_balance FROM wp_latepoint_gift_cards WHERE id=$id"); }
function card($code,$bal){ $c=new OsGiftCardModel(); $c->code=$code; $c->initial_balance=$bal; $c->current_balance=$bal; $c->status='active'; $c->save(); return $c; }
function paid($card,$amount,$order=900){ $card->deduct_balance($amount,$order,5,'x'); $t=new OsTransactionModel(); $t->amount=$amount; $t->token=$card->code; $t->order_id=$order; return $t; }

echo "1. the refund button shows for gift card payments\n";
$t=new OsTransactionModel(); $t->processor='gift_card';
check('gift card payment', OsGiftCardsFeatureHelper::transaction_is_refund_available(false,$t)===true);
$o=new OsTransactionModel(); $o->processor='stripe';
check('other payments untouched', OsGiftCardsFeatureHelper::transaction_is_refund_available(false,$o)===false);

echo "2. partial refund\n";
$c=card('GC-REFUNDTEST01',100); $t=paid($c,40);
check('card paid 40: balance 60', bal($c->id)==60.0);
$r=OsGiftCardsFeatureHelper::process_refund(false,$t,'15');
check('15 goes back on the card', bal($c->id)==75.0);
check('LatePoint refund recorded', $r instanceof OsTransactionRefundModel && (float)$r->amount===15.0 && $r->token==='GC-REFUNDTEST01' && $r->transaction_id===7);
check('ledger shows the order nets 25', OsGiftCardsHelper::get_order_charges(900)[(int)$c->id]==25.0);

echo "3. the rest, and limits\n";
$t->refunded=15;
check('more than is left on the payment is refused', thrown(fn()=>OsGiftCardsFeatureHelper::process_refund(false,$t,'30'))==='Invalid Refund Amount');
$r=OsGiftCardsFeatureHelper::process_refund(false,$t,null);
check('no amount = what is left (25)', (float)$r->amount===25.0 && bal($c->id)==100.0);
$t->can=false; check('already fully refunded is refused', thrown(fn()=>OsGiftCardsFeatureHelper::process_refund(false,$t,'1'))==='Invalid Transaction'); $t->can=true; $t->refunded=0;

echo "4. cannot return the same money twice\n";
$c2=card('GC-REFUNDTEST02',50); $t2=paid($c2,20,901);
OsGiftCardsFeatureHelper::refund_order(901); // order cancelled first: everything goes back
check('cancel returned the 20', bal($c2->id)==50.0);
check('refund button after that is refused', thrown(fn()=>OsGiftCardsFeatureHelper::process_refund(false,$t2,'20'))==='This much has already been returned to the gift card.');
check('card balance unchanged', bal($c2->id)==50.0);
$c3=card('GC-REFUNDTEST03',50); $t3=paid($c3,20,902);
OsGiftCardsFeatureHelper::process_refund(false,$t3,'20');
OsGiftCardsFeatureHelper::refund_order(902); // refunded by hand, then cancelled: nothing more to return
check('cancelling after a manual refund returns nothing extra', bal($c3->id)==50.0);

echo "5. missing card / other processor\n";
$t4=new OsTransactionModel(); $t4->amount=10; $t4->token='GC-NOSUCHCARD00'; $t4->order_id=903;
check('card no longer exists', strpos((string)thrown(fn()=>OsGiftCardsFeatureHelper::process_refund(false,$t4,'5')),'no longer exists')!==false);
check('not a gift card payment: passed through', OsGiftCardsFeatureHelper::process_refund('keep',$o,'5')==='keep');

echo "\n$pass passed, $fail failed\n"; exit($fail?1:0);
