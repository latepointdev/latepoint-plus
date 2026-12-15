<?php
require __DIR__.'/stubs2.php';
class OsInvoiceModel extends OsModel { public $id,$status,$charge_amount; function __construct($id=false){ $this->table_name='x'; } }
class OsOrderModel extends OsModel { public $id,$customer_id=null; function __construct($id=false){ $this->id=$id; } }
class OsOrdersHelper{} class OsCartsHelper{}
$base=__DIR__.'/../lib/modules/gift-cards/';
foreach(['models/gift_card_model','models/gift_card_transaction_model','models/gift_card_offer_model','models/gift_card_purchase_model','helpers/gift_cards_helper','helpers/gift_card_sales_helper'] as $f) require $base.$f.'.php';
global $wpdb; $pass=0;$fail=0;
function check($n,$c){ global $pass,$fail; if($c){$pass++;echo "  ok   $n\n";}else{$fail++;echo "  FAIL $n\n";} }
function mk($code,$bal,$extra=[]){ global $wpdb; $wpdb->insert('wp_latepoint_gift_cards',array_merge(['code'=>$code,'initial_balance'=>$bal,'current_balance'=>$bal,'status'=>'active','created_at'=>gmdate('Y-m-d H:i:s')],$extra)); return (int)$wpdb->insert_id; }
function bal($id){ global $wpdb; return (float)$wpdb->get_var("SELECT current_balance FROM wp_latepoint_gift_cards WHERE id=$id"); }
function st($id){ global $wpdb; return $wpdb->get_var("SELECT status FROM wp_latepoint_gift_cards WHERE id=$id"); }
function led($id){ global $wpdb; return $wpdb->get_results("SELECT * FROM wp_latepoint_gift_card_transactions WHERE gift_card_id=$id ORDER BY id"); }

echo "1. deduct is atomic and partial\n";
$id=mk('GC-AAAAAAAAAAAA',100);
$a=new OsGiftCardModel($id); $b=new OsGiftCardModel($id);
check('first deduct 80 takes 80', abs($a->deduct_balance(80,1)-80)<1e-9);
check('stale copy asking 80 gets only the 20 left', abs($b->deduct_balance(80,2)-20)<1e-9);
check('balance 0 and depleted', bal($id)==0.0 && st($id)==='depleted');
check('two charge rows', count(led($id))==2 && led($id)[0]->amount==80 && led($id)[1]->amount==20);
check('depleted card gives 0', (new OsGiftCardModel($id))->deduct_balance(5,3)==0);

echo "2. add_balance is SQL increment and reactivates\n";
$c=new OsGiftCardModel($id); $d=new OsGiftCardModel($id);
check('refund 30', $c->add_balance(30,'refund',1));
check('refund 15 from stale copy', $d->add_balance(15,'refund',2));
check('both refunds landed (45)', bal($id)==45.0);
check('card active again', st($id)==='active');
check('ledger before/after exact', led($id)[2]->balance_after==30 && led($id)[3]->balance_before==30 && led($id)[3]->balance_after==45);
check('zero/negative refunds refused', !$c->add_balance(0) && !$c->add_balance(-5));

echo "3. negatives clamped\n";
$n=new OsGiftCardModel(); $n->code='GC-NEG'; $n->initial_balance='-50'; $n->current_balance='-50'; $n->save();
check('-50 does not become 50 or stay negative', bal($n->id)==0.0);

echo "4. expiry uses the site's today\n";
$GLOBALS['__now']=strtotime('2026-12-15 12:00:00');
$e1=mk('GC-EXPTODAY0000',10,['expires_at'=>'2026-12-15']);
$e2=mk('GC-EXPYESTER000',10,['expires_at'=>'2026-12-14']);
check('card is usable through its expiry day', OsGiftCardsHelper::validate_gift_card_for_use('GC-EXPTODAY0000')['is_valid']===true);
check('yesterday card rejected', OsGiftCardsHelper::validate_gift_card_for_use('GC-EXPYESTER000')['is_valid']===false);
check('and marked expired', st($e2)==='expired');
$e3=mk('GC-EXPYESTER001',10,['expires_at'=>'2026-12-10']);
check('cron expiry sweep expires 1 card, leaves today', OsGiftCardsHelper::expire_old_cards()===1 && st($e3)==='expired' && st($e1)==='active');

echo "5. customer restriction & throttle\n";
$p=mk('GC-PRIVATE00000',50,['customer_id'=>7]);
check('other customer refused', OsGiftCardsHelper::validate_gift_card_for_use('GC-PRIVATE00000',null,8)['is_valid']===false);
check('owner accepted', OsGiftCardsHelper::validate_gift_card_for_use('GC-PRIVATE00000',null,7)['is_valid']===true);
$_SERVER['REMOTE_ADDR']='1.2.3.4';
for($i=0;$i<10;$i++) OsGiftCardsHelper::throttle_hit('apply');
check('blocked after 10 misses', OsGiftCardsHelper::throttle_blocked('apply')===true);
check('shared message', stripos(OsGiftCardsHelper::throttle_message(),'too many')!==false);

echo "6. code shape\n";
$codes=[]; for($i=0;$i<50;$i++){ $codes[]=OsGiftCardsHelper::generate_unique_code('GIFT'); }
check('12 random chars after prefix', preg_match('/^GIFT-[A-Z0-9]{12}$/',$codes[0])===1);
check('looks_like recognises generated codes', OsGiftCardsHelper::looks_like_gift_card_code($codes[0]) && !OsGiftCardsHelper::looks_like_gift_card_code('SUMMER10'));
check('50 distinct codes', count(array_unique($codes))===50);

echo "7. Courses path: full amount or nothing\n";
$o=new OsOrderModel(500); $o->id=500;
$g=new OsGiftCardModel(mk('GC-COURSE000000',30));
$r=OsGiftCardsHelper::process_gift_card_payment($g,$o,50,1);
check('asking 50 from a 30 card fails', $r['success']===false);
check('nothing left taken (balance restored to 30)', bal($g->id)==30.0);
$g2=new OsGiftCardModel($g->id);
$r=OsGiftCardsHelper::process_gift_card_payment($g2,$o,25,1);
check('asking 25 works', $r['success']===true && bal($g->id)==5.0);

echo "8. order refund is idempotent and capped\n";
check('order 500 net charge is 25', abs(OsGiftCardsHelper::get_order_charges(500)[$g->id]-25)<1e-9);
$back=OsGiftCardsHelper::refund_order_credit(500,null,'enrolment failed');
check('refunded 25', abs($back-25)<1e-9 && bal($g->id)==30.0);
check('second refund returns nothing', OsGiftCardsHelper::refund_order_credit(500)==0 && bal($g->id)==30.0);
$g3=new OsGiftCardModel($g->id); $g3->deduct_balance(10,501,1);
check('partial refund cap', abs(OsGiftCardsHelper::refund_order_credit(501,4)-4)<1e-9 && bal($g->id)==24.0);

echo "9. selling: issuance happens exactly once\n";
function mkp($status='pending',$extra=[]){ global $wpdb; $wpdb->insert('wp_latepoint_gift_card_purchases',array_merge(['offer_id'=>1,'order_id'=>900+mt_rand(1,9999),'invoice_id'=>mt_rand(1,99999),'offer_name'=>'£50 card','buyer_name'=>'Bo Buyer','buyer_email'=>'bo@example.com','recipient_name'=>'Ray','recipient_email'=>'ray@example.com','message'=>'Happy birthday','view_token'=>'tok'.mt_rand(),'price'=>40,'value'=>50,'valid_days'=>30,'status'=>$status,'created_at'=>gmdate('Y-m-d H:i:s'),'updated_at'=>gmdate('Y-m-d H:i:s')],$extra)); return (int)$wpdb->insert_id; }
function pur($id){ $m=new OsGiftCardPurchaseModel($id); return $m; }
$pid=mkp(); $GLOBALS['__mail']=[];
OsGiftCardSalesHelper::issue_card(pur($pid));
OsGiftCardSalesHelper::issue_card(pur($pid));   // duplicate payment notification
OsGiftCardSalesHelper::issue_card(pur($pid));
$cards=$wpdb->get_results("SELECT * FROM wp_latepoint_gift_cards WHERE name LIKE '£50 card%'");
check('exactly one card issued', count($cards)===1);
check('card holds the purchased value', $cards[0]->current_balance==50 && $cards[0]->initial_balance==50);
check('expires 30 days out (site date)', $cards[0]->expires_at===date('Y-m-d',$GLOBALS['__now']+30*86400));
check('sale is issued and linked', pur($pid)->status==='issued' && (int)pur($pid)->gift_card_id===(int)$cards[0]->id);
check('buyer and recipient emailed once each', count($GLOBALS['__mail'])===2);
check('card code in both emails', strpos($GLOBALS['__mail'][0][2],$cards[0]->code)!==false && strpos($GLOBALS['__mail'][1][2],$cards[0]->code)!==false);
check('recipient email carries the message', strpos($GLOBALS['__mail'][1][2],'Happy birthday')!==false);

echo "10. cancelling a sale switches its card off\n";
$po=pur($pid)->order_id;
OsGiftCardSalesHelper::cancel_sale($po);
check('card inactive', st($cards[0]->id)==='inactive');
check('sale cancelled', pur($pid)->status==='cancelled');
check('inactive card cannot be used', OsGiftCardsHelper::validate_gift_card_for_use($cards[0]->code)['is_valid']===false);

echo "11. recovery job\n";
$stuck=mkp('issuing',['updated_at'=>gmdate('Y-m-d H:i:s',time()-3600)]);
$fresh=mkp('issuing');
$linked=mkp('issuing',['updated_at'=>gmdate('Y-m-d H:i:s',time()-3600),'gift_card_id'=>$cards[0]->id]);
OsGiftCardSalesHelper::recover_sales();
check('old unlinked claim goes back to pending', pur($stuck)->status==='pending');
check('recent claim left alone', pur($fresh)->status==='issuing');
check('claim whose card exists is completed, not re-issued', pur($linked)->status==='issued');

echo "\n$pass passed, $fail failed\n"; exit($fail?1:0);
