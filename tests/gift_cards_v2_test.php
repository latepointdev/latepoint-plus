<?php
require __DIR__.'/stubs2.php';
define('LATEPOINT_TABLE_TRANSACTIONS','wp_latepoint_transactions');
define('LATEPOINT_TRANSACTION_STATUS_SUCCEEDED','succeeded');
define('LATEPOINT_ORDER_STATUS_CANCELLED','cancelled');
class WP_Error { public $c,$m; function __construct($c,$m){$this->c=$c;$this->m=$m;} function get_error_message(){return $this->m;} }
function is_wp_error($x){ return $x instanceof WP_Error; }
class OsAuthHelper { static $id=0; static function get_logged_in_customer_id(){ return self::$id; } }
class OsStepsHelper{ static function get_customer_object_id(){ return 0; } }
class OsInvoiceModel extends OsModel { public $id,$status,$charge_amount; function __construct($id=false){ $this->table_name='x'; } }
class OsCustomerModel extends OsModel { public $id,$email,$full_name; function __construct($id=false){ $this->table_name='x'; } }
class OsOrderModel extends OsModel { public $id,$customer_id,$total,$status,$confirmation_code='ABC123';
  function __construct($id=false){ $this->id=$id; if($id){ global $wpdb; $r=$wpdb->get_row("SELECT * FROM wp_orders_stub WHERE id=".(int)$id); if($r){ $this->customer_id=$r->customer_id; $this->total=$r->total; $this->status=$r->status; } } }
  function get_total_amount_paid_from_transactions(){ global $wpdb; return (float)$wpdb->get_var("SELECT COALESCE(SUM(amount),0) FROM wp_latepoint_transactions WHERE order_id=".(int)$this->id); } }
class OsOrdersHelper{} class OsCartsHelper{}
$base=__DIR__.'/../lib/modules/gift-cards/';
foreach(['models/gift_card_model','models/gift_card_transaction_model','models/gift_card_offer_model','models/gift_card_purchase_model','helpers/gift_cards_helper','helpers/gift_card_sales_helper','helpers/store_credit_helper'] as $f) require $base.$f.'.php';
global $wpdb; $pass=0;$fail=0;
$wpdb->pdo->exec("CREATE TABLE wp_latepoint_transactions (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, amount NUMERIC, status TEXT, processor TEXT)");
$wpdb->pdo->exec("CREATE TABLE wp_orders_stub (id INTEGER PRIMARY KEY, customer_id INTEGER, total NUMERIC, status TEXT)");
function check($n,$c){ global $pass,$fail; if($c){$pass++;echo "  ok   $n\n";}else{$fail++;echo "  FAIL $n\n";} }
function mk($code,$bal,$extra=[]){ global $wpdb; $wpdb->insert('wp_latepoint_gift_cards',array_merge(['code'=>$code,'initial_balance'=>$bal,'current_balance'=>$bal,'status'=>'active','kind'=>'gift','created_at'=>gmdate('Y-m-d H:i:s')],$extra)); return (int)$wpdb->insert_id; }
function bal($id){ global $wpdb; return (float)$wpdb->get_var("SELECT current_balance FROM wp_latepoint_gift_cards WHERE id=$id"); }
function mails(){ return $GLOBALS['__mail'] ?? []; }
function reset_mail(){ $GLOBALS['__mail']=[]; }
function mkpurchase($card,$extra=[]){ global $wpdb; $wpdb->insert('wp_latepoint_gift_card_purchases',array_merge(['order_id'=>900+$card,'buyer_name'=>'Bea Buyer','buyer_email'=>'bea@x.test','recipient_name'=>'Ray','recipient_email'=>'ray@x.test','message'=>'Happy birthday','view_token'=>'tok'.$card,'price'=>50,'value'=>50,'gift_card_id'=>$card,'status'=>'issued','created_at'=>gmdate('Y-m-d H:i:s')],$extra)); return (int)$wpdb->insert_id; }
$GLOBALS['__now']=strtotime('2026-12-15 12:00:00');
$GLOBALS['__opt']['date_format']='Y-m-d';
$send=new ReflectionMethod('OsGiftCardSalesHelper','send_emails'); $send->setAccessible(true);

echo "1. delivery date validation\n";
check('empty is fine', OsGiftCardSalesHelper::is_valid_delivery_date(''));
check('today is fine', OsGiftCardSalesHelper::is_valid_delivery_date('2026-12-15'));
check('yesterday refused', !OsGiftCardSalesHelper::is_valid_delivery_date('2026-12-14'));
check('next month fine', OsGiftCardSalesHelper::is_valid_delivery_date('2027-01-15'));
check('two years ahead refused', !OsGiftCardSalesHelper::is_valid_delivery_date('2028-12-15'));
check('garbage / 31 Feb refused', !OsGiftCardSalesHelper::is_valid_delivery_date('soon') && !OsGiftCardSalesHelper::is_valid_delivery_date('2027-02-31'));

echo "2. send now vs send on a date\n";
$c1=mk('GC-NOWNOWNOW001',50); $p1=mkpurchase($c1); reset_mail();
$send->invoke(null,new OsGiftCardPurchaseModel($p1),new OsGiftCardModel($c1));
check('buyer receipt + recipient card = 2 emails', count(mails())==2 && mails()[0][0]==='bea@x.test' && mails()[1][0]==='ray@x.test');
check('recipient email carries the code and message', strpos(mails()[1][2],'GC-NOWNOWNOW001')!==false && strpos(mails()[1][2],'Happy birthday')!==false);
check('marked delivered', $wpdb->get_var("SELECT delivered_at FROM wp_latepoint_gift_card_purchases WHERE id=$p1")!==null);

$c2=mk('GC-LATERLATER01',50); $p2=mkpurchase($c2,['deliver_on'=>'2026-12-25']); reset_mail();
$send->invoke(null,new OsGiftCardPurchaseModel($p2),new OsGiftCardModel($c2));
check('scheduled: only the buyer is emailed now', count(mails())==1 && mails()[0][0]==='bea@x.test' && strpos(mails()[0][2],'will email this gift card to ray@x.test')!==false);
reset_mail(); OsGiftCardSalesHelper::deliver_scheduled();
check('before the day nothing goes out', count(mails())==0);
$GLOBALS['__now']=strtotime('2026-12-25 07:00:00');
OsGiftCardSalesHelper::deliver_scheduled();
check('on the day the recipient gets it', count(mails())==1 && mails()[0][0]==='ray@x.test');
OsGiftCardSalesHelper::deliver_scheduled(); OsGiftCardSalesHelper::deliver_scheduled();
check('and only once however often the job runs', count(mails())==1);
$GLOBALS['__now']=strtotime('2026-12-15 12:00:00');

echo "3. resend\n";
reset_mail();
check('resend goes to the sale recipient', OsGiftCardSalesHelper::resend_card(new OsGiftCardModel($c1))===true && mails()[0][0]==='ray@x.test');
reset_mail();
check('resend to a chosen address', OsGiftCardSalesHelper::resend_card(new OsGiftCardModel($c1),'other@x.test')===true && mails()[0][0]==='other@x.test');
check('bad address is an error', is_wp_error(OsGiftCardSalesHelper::resend_card(new OsGiftCardModel($c1),'nope')) && count(mails())==1);
$manual=mk('GC-MANUALCARD01',20);
check('a hand-made card needs an address', is_wp_error(OsGiftCardSalesHelper::resend_card(new OsGiftCardModel($manual))));
$dead=mk('GC-DEADCARD0001',0,['status'=>'depleted']);
check('a used-up card is not resent', is_wp_error(OsGiftCardSalesHelper::resend_card(new OsGiftCardModel($dead),'a@x.test')));
check('email_card refuses a bad address', OsGiftCardSalesHelper::email_card(new OsGiftCardModel($manual),'x')===false);

echo "4. expiry reminders\n";
$wpdb->pdo->exec("DELETE FROM wp_latepoint_gift_cards"); $wpdb->pdo->exec("DELETE FROM wp_latepoint_gift_card_purchases");
$GLOBALS['__opt']['latepoint_plus_gift_cards_reminder_days']=14;
$soon=mk('GC-SOON00000001',30,['expires_at'=>'2026-12-25']); mkpurchase($soon,['deliver_on'=>null]);
$far=mk('GC-FAR000000001',30,['expires_at'=>'2027-06-01']);
$empty=mk('GC-EMPTY0000001',0,['expires_at'=>'2026-12-20','status'=>'depleted']);
$past=mk('GC-PAST00000001',30,['expires_at'=>'2026-12-01']);
$noexp=mk('GC-NOEXP0000001',30);
reset_mail(); OsGiftCardSalesHelper::send_expiry_reminders();
check('exactly one reminder, for the card about to expire', count(mails())==1 && strpos(mails()[0][2],'GC-SOON00000001')!==false && mails()[0][0]==='ray@x.test');
check('reminder states balance and date', strpos(mails()[0][2],'30.00')!==false && strpos(mails()[0][2],'2026')!==false);
OsGiftCardSalesHelper::send_expiry_reminders();
check('never sent twice', count(mails())==1);
$GLOBALS['__opt']['latepoint_plus_gift_cards_reminder_days']=0; $wpdb->pdo->exec("UPDATE wp_latepoint_gift_cards SET reminded_at=NULL"); reset_mail();
OsGiftCardSalesHelper::send_expiry_reminders();
check('0 days switches reminders off', count(mails())==0);
$GLOBALS['__opt']['latepoint_plus_gift_cards_reminder_days']=14;

echo "5. outstanding balance\n";
$wpdb->pdo->exec("DELETE FROM wp_latepoint_gift_cards");
mk('GC-A0000000001',40); mk('GC-B0000000001',25,['expires_at'=>'2026-12-15']); mk('GC-C0000000001',99,['expires_at'=>'2026-12-10']); mk('GC-D0000000001',70,['kind'=>'credit','customer_id'=>5]);
check('counts live gift cards only (40 + 25)', abs(OsGiftCardsHelper::get_total_active_balance()-65)<1e-9);
check('store credit totalled separately', abs(OsStoreCreditHelper::get_total_credit()-70)<1e-9);

echo "6. store credit account\n";
$a=OsStoreCreditHelper::get_account(7,true); $b=OsStoreCreditHelper::get_account(7,true);
check('one account per customer', $a && $b && $a->id==$b->id && $a->kind==='credit' && (int)$a->customer_id===7);
check('no account without create', OsStoreCreditHelper::get_account(8)===null);
check('add credit', OsStoreCreditHelper::add_credit(7,25,'adjustment',null,'Goodwill') && abs(OsStoreCreditHelper::get_balance(7)-25)<1e-9);
check('refuses zero and negative', !OsStoreCreditHelper::add_credit(7,0) && !OsStoreCreditHelper::add_credit(7,-4));
$acc=OsStoreCreditHelper::get_account(7);
check('spend part of it', abs($acc->deduct_balance(10,501,7)-10)<1e-9 && abs(OsStoreCreditHelper::get_balance(7)-15)<1e-9);
$acc->deduct_balance(15,502,7);
check('spent to zero it is NOT depleted', $wpdb->get_var("SELECT status FROM wp_latepoint_gift_cards WHERE id={$acc->id}")==='active');
check('top-up later works', OsStoreCreditHelper::add_credit(7,5) && abs(OsStoreCreditHelper::get_balance(7)-5)<1e-9);
check('is_valid true with balance', (new OsGiftCardModel($acc->id))->is_valid());
$wpdb->pdo->exec("UPDATE wp_latepoint_gift_cards SET expires_at='2020-01-01' WHERE id={$acc->id}");
$reload=new OsGiftCardModel($acc->id); $reload->before_save_for_test=1;
$m=new ReflectionMethod($reload,'before_save'); $m->setAccessible(true); $m->invoke($reload);
check('credit never keeps an expiry date', $reload->expires_at===null);

echo "7. store credit needs a signed-in owner\n";
OsAuthHelper::$id=0;
$v=OsGiftCardsHelper::validate_gift_card_for_use($acc->code);
check('guest refused', empty($v['is_valid']));
OsAuthHelper::$id=9; $v=OsGiftCardsHelper::validate_gift_card_for_use($acc->code);
check('another customer refused', empty($v['is_valid']));
OsAuthHelper::$id=7; $v=OsGiftCardsHelper::validate_gift_card_for_use($acc->code);
check('the owner accepted', !empty($v['is_valid']));
check('apply_credit refuses a guest', (OsAuthHelper::$id=0) || !OsGiftCardsHelper::apply_credit_to_current_cart()['is_valid']);
OsAuthHelper::$id=7;

echo "8. cashback\n";
$GLOBALS['__opt']['latepoint_plus_cashback_percent']=5;
function mkorder($id,$cust,$total,$status='approved'){ global $wpdb; $wpdb->pdo->exec("INSERT INTO wp_orders_stub VALUES($id,$cust,$total,'$status')"); }
function pay($order,$amt,$proc='stripe'){ global $wpdb; $wpdb->pdo->exec("INSERT INTO wp_latepoint_transactions (order_id,amount,status,processor) VALUES($order,$amt,'succeeded','$proc')"); }
$wpdb->pdo->exec("DELETE FROM wp_latepoint_gift_cards"); $wpdb->pdo->exec("DELETE FROM wp_latepoint_gift_card_transactions");
mkorder(1,20,100); pay(1,40);
OsStoreCreditHelper::sync_order(new OsOrderModel(1));
check('part paid earns nothing yet', OsStoreCreditHelper::get_balance(20)==0);
pay(1,60); OsStoreCreditHelper::sync_order(new OsOrderModel(1));
check('paid in full earns 5% of 100 = 5.00', abs(OsStoreCreditHelper::get_balance(20)-5)<1e-9);
OsStoreCreditHelper::sync_order(new OsOrderModel(1)); OsStoreCreditHelper::on_transaction_created((object)['order_id'=>1]);
check('re-running never pays twice', abs(OsStoreCreditHelper::get_balance(20)-5)<1e-9);
$wpdb->pdo->exec("UPDATE wp_orders_stub SET status='cancelled' WHERE id=1");
OsStoreCreditHelper::sync_order(new OsOrderModel(1));
check('cancelling takes it back', abs(OsStoreCreditHelper::get_balance(20))<1e-9);
$types=array_map(fn($r)=>$r->transaction_type,$wpdb->get_results("SELECT transaction_type FROM wp_latepoint_gift_card_transactions ORDER BY id"));
check('ledger shows loyalty then loyalty_reversal', $types===['loyalty','loyalty_reversal']);
OsStoreCreditHelper::sync_order(new OsOrderModel(1));
check('and cancelled twice takes nothing more', abs(OsStoreCreditHelper::get_balance(20))<1e-9);

mkorder(2,21,100); pay(2,40,'gift_card'); pay(2,60);
OsStoreCreditHelper::sync_order(new OsOrderModel(2));
check('gift card money earns no cashback: 5% of 60 = 3.00', abs(OsStoreCreditHelper::get_balance(21)-3)<1e-9);
mkorder(3,22,50); pay(3,50,'gift_card');
OsStoreCreditHelper::sync_order(new OsOrderModel(3));
check('order paid wholly by gift card earns nothing', OsStoreCreditHelper::get_balance(22)==0);
$wpdb->insert('wp_latepoint_gift_card_purchases',['order_id'=>4,'buyer_email'=>'a@x.test','price'=>50,'status'=>'pending','view_token'=>'t4']);
mkorder(4,23,50); pay(4,50);
OsStoreCreditHelper::sync_order(new OsOrderModel(4));
check('buying a gift card earns nothing', OsStoreCreditHelper::get_balance(23)==0);
$GLOBALS['__opt']['latepoint_plus_cashback_percent']=0; mkorder(5,24,100); pay(5,100);
OsStoreCreditHelper::sync_order(new OsOrderModel(5));
check('0% switches cashback off', OsStoreCreditHelper::get_balance(24)==0);
$GLOBALS['__opt']['latepoint_plus_cashback_percent']=5; mkorder(6,25,100); pay(6,100);
OsStoreCreditHelper::get_account(25,true)->deduct_balance(0,6,25);
OsStoreCreditHelper::sync_order(new OsOrderModel(6));
$acc25=OsStoreCreditHelper::get_account(25); $acc25->deduct_balance(5,99,25);
$wpdb->pdo->exec("UPDATE wp_orders_stub SET status='cancelled' WHERE id=6");
OsStoreCreditHelper::sync_order(new OsOrderModel(6));
check('clawback after spending cannot go below zero', OsStoreCreditHelper::get_balance(25)==0);

echo "\n$pass passed, $fail failed\n";
exit($fail?1:0);
