<?php
// Gift cards: buyer-chosen amounts (offer model + sale creation).
require __DIR__.'/stubs2.php';
define('LATEPOINT_TABLE_GIFT_CARD_OFFERS','wp_latepoint_gift_card_offers');
define('LATEPOINT_ORDER_STATUS_OPEN','open'); define('LATEPOINT_PAYMENT_TIME_NOW','now'); define('LATEPOINT_PAYMENT_PORTION_FULL','full');
class WP_Error { public $c,$m; function __construct($c,$m){$this->c=$c;$this->m=$m;} function get_error_message(){return $this->m;} }
function esc_html($s){return htmlspecialchars((string)$s);}
function is_wp_error($x){ return $x instanceof WP_Error; }
// Sale creation stand-ins
class OsCustomerModel { public $id=5,$first_name,$last_name,$email; function where($w){return $this;} function set_limit($l){return $this;} function get_results_as_models(){ return $this; } function save($x=false){ return true; } }
class OsOrderModel { public $id,$total,$subtotal,$status,$payment_time,$source_url,$initial_payment_data,$price_breakdown,$customer_id; function save(){ $this->id=77; return true; } }
class OsInvoicesHelper { static function generate_invoice_data_from_order($o){ return ['from'=>'x']; } }
class OsInvoiceModel { public $id,$order_id,$charge_amount,$payment_portion,$data; function save(){ $this->id=88; return true; } function get_pay_url(){ return 'https://x.test/pay'; } }
$base=__DIR__.'/../lib/modules/gift-cards/';
foreach(['models/gift_card_offer_model','models/gift_card_purchase_model','models/gift_card_model','models/gift_card_transaction_model','helpers/gift_cards_helper','helpers/gift_card_sales_helper'] as $f) require $base.$f.'.php';
global $wpdb; $pass=0;$fail=0;
function check($n,$c){ global $pass,$fail; if($c){$pass++;echo "  ok   $n\n";}else{$fail++;echo "  FAIL $n\n";} }
$wpdb->pdo->exec("CREATE TABLE wp_latepoint_gift_card_offers (id INTEGER PRIMARY KEY AUTOINCREMENT, token TEXT, name TEXT, price NUMERIC, value NUMERIC, valid_days INTEGER, custom_amount INTEGER, min_amount NUMERIC, max_amount NUMERIC, amount_presets TEXT, bonus_percent NUMERIC, service_ids TEXT, status TEXT, created_at TEXT, updated_at TEXT)");

function offer($extra=[]){ $o=new OsGiftCardOfferModel(); $o->name='Any amount'; $o->price=1; $o->value=1; $o->valid_days=365; $o->custom_amount=1; $o->min_amount=10; $o->max_amount=200; $o->amount_presets='25, 50,100'; $o->bonus_percent=0; foreach($extra as $k=>$v) $o->$k=$v; $o->save(); return $o; }

echo "1. fixed offers are unchanged\n";
$f=new OsGiftCardOfferModel(); $f->name='$30'; $f->price=30; $f->value=35; $f->save();
check('a fixed offer is not custom', !$f->is_custom());
check('custom flag stays off', (int)$f->custom_amount===0);

echo "2. custom offers\n";
$o=offer();
check('is custom', $o->is_custom());
check('price/value kept at the smallest card for lists', (float)$o->price===10.0 && (float)$o->value===10.0);
check('smallest / largest', $o->get_min_amount()===10.0 && $o->get_max_amount()===200.0);
check('no max falls back to the hard ceiling', offer(['max_amount'=>0])->get_max_amount()===(float)OsGiftCardOfferModel::HARD_MAX_AMOUNT);
check('max above the ceiling is capped', offer(['max_amount'=>999999])->get_max_amount()===(float)OsGiftCardOfferModel::HARD_MAX_AMOUNT);
check('custom without a minimum is not custom', !offer(['min_amount'=>0])->is_custom() || offer(['min_amount'=>0])->get_min_amount()>=0.01);

echo "3. quick amounts\n";
check('presets parsed and sorted', $o->get_presets()===[25.0,50.0,100.0]);
$p=offer(['amount_presets'=>'5, 25;300, 25, abc, 60']);
check('presets outside min/max dropped, duplicates merged', $p->get_presets()===[25.0,60.0]);
check('at most six', count(offer(['min_amount'=>1,'max_amount'=>500,'amount_presets'=>'1,2,3,4,5,6,7,8'])->get_presets())===6);

echo "4. amount validation\n";
check('inside range ok', $o->validate_amount('42.50')===42.5);
check('thousands separator is not a decimal point', offer(['max_amount'=>5000])->validate_amount('1,250')===1250.0);
check('currency symbol stripped', $o->validate_amount('$75')===75.0);
check('exact minimum', $o->validate_amount('10')===10.0);
check('exact maximum', $o->validate_amount('200')===200.0);
foreach(['9.99','200.01','0','','abc','-50',null,[]] as $bad){ check('refused: '.json_encode($bad), is_wp_error($o->validate_amount($bad))); }
check('three decimals rounded', $o->validate_amount('10.004')===10.0);

echo "5. bonus credit\n";
$b=offer(['bonus_percent'=>10]);
check('10% bonus on 50 = 55', $b->value_for_amount(50)===55.0);
check('no bonus = same', $o->value_for_amount(50)===50.0);
check('negative bonus ignored', offer(['bonus_percent'=>-20])->value_for_amount(50)===50.0);
check('bonus capped at 500%', (float)offer(['bonus_percent'=>9000])->bonus_percent===500.0);

echo "6. sale creation uses the amount typed\n";
$buyer=['first_name'=>'Bea','last_name'=>'Buyer','buyer_email'=>'bea@x.test','recipient_name'=>'','recipient_email'=>'','message'=>'','deliver_on'=>''];
$inv=OsGiftCardSalesHelper::create_sale($b,$buyer+['amount'=>'50']);
check('invoice returned', $inv instanceof OsInvoiceModel);
check('invoice charges 50', (float)$inv->charge_amount===50.0);
$row=$wpdb->get_row("SELECT * FROM wp_latepoint_gift_card_purchases ORDER BY id DESC LIMIT 1");
check('purchase price 50, credit 55', (float)$row->price===50.0 && (float)$row->value===55.0);
check('purchase keeps the offer name', $row->offer_name==='Any amount');
$n=(int)$wpdb->get_var("SELECT COUNT(*) FROM wp_latepoint_gift_card_purchases");
$bad=OsGiftCardSalesHelper::create_sale($b,$buyer+['amount'=>'5000']);
check('amount above max refused', is_wp_error($bad));
$bad2=OsGiftCardSalesHelper::create_sale($b,$buyer);
check('no amount refused', is_wp_error($bad2));
check('refused sales leave no records', (int)$wpdb->get_var("SELECT COUNT(*) FROM wp_latepoint_gift_card_purchases")===$n);
$fixed=OsGiftCardSalesHelper::create_sale($f,$buyer+['amount'=>'1']);
$row=$wpdb->get_row("SELECT * FROM wp_latepoint_gift_card_purchases ORDER BY id DESC LIMIT 1");
check('fixed offer ignores any posted amount', (float)$row->price===30.0 && (float)$row->value===35.0 && (float)$fixed->charge_amount===30.0);

echo "\n$pass passed, $fail failed\n"; exit($fail?1:0);
