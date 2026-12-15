<?php
// Gift card packages: credit limited to chosen services.
require __DIR__.'/stubs2.php';
define('LATEPOINT_TABLE_GIFT_CARD_OFFERS','wp_latepoint_gift_card_offers');
define('LATEPOINT_ITEM_VARIANT_BOOKING','booking');
class OsServiceModel { public $id,$name; static $all=[1=>'Hatha',2=>'Vinyasa',3=>'Pilates']; function __construct($id=false){ if($id && isset(self::$all[$id])){ $this->id=$id; $this->name=self::$all[$id]; } } }
$base=__DIR__.'/../lib/modules/gift-cards/';
foreach(['models/gift_card_offer_model','models/gift_card_purchase_model','models/gift_card_model','models/gift_card_transaction_model','helpers/gift_cards_helper'] as $f) require $base.$f.'.php';
global $wpdb; $pass=0;$fail=0;
function check($n,$c){ global $pass,$fail; if($c){$pass++;echo "  ok   $n\n";}else{$fail++;echo "  FAIL $n\n";} }
$wpdb->pdo->exec("CREATE TABLE wp_latepoint_gift_card_offers (id INTEGER PRIMARY KEY AUTOINCREMENT, token TEXT, name TEXT, price NUMERIC, value NUMERIC, valid_days INTEGER, custom_amount INTEGER, min_amount NUMERIC, max_amount NUMERIC, amount_presets TEXT, bonus_percent NUMERIC, service_ids TEXT, status TEXT, created_at TEXT, updated_at TEXT)");

class FakeItem { public $item_data; private $total; private $booking; function __construct($sid,$total,$booking=true){ $this->item_data=json_encode(['service_id'=>$sid]); $this->total=$total; $this->booking=$booking; } function is_booking(){ return $this->booking; } function get_total(){ return $this->total; } }
class FakeCart { private $items; function __construct($i){ $this->items=$i; } function get_items(){ return $this->items; } }
function card($ids,$balance=100){ $c=new OsGiftCardModel(); $c->service_ids=$ids; $c->current_balance=$balance; return $c; }

echo "1. parsing service ids\n";
check('comma list', OsGiftCardsHelper::parse_service_ids('3, 7,x,3,0,-2')===[3,7]);
check('array', OsGiftCardsHelper::parse_service_ids(['4','4','9'])===[4,9]);
check('empty / null / junk', OsGiftCardsHelper::parse_service_ids('')===[] && OsGiftCardsHelper::parse_service_ids(null)===[] && OsGiftCardsHelper::parse_service_ids(5)===[]);
check('to string', OsGiftCardsHelper::service_ids_to_string(' 2 ;1,2')==='2,1');
check('to string is capped', strlen(OsGiftCardsHelper::service_ids_to_string(range(1000,1100)))<=255);

echo "2. card restriction\n";
check('no list = any service', !card('')->is_restricted() && !card(null)->is_restricted());
check('list = package', card('1,2')->is_restricted() && card('1,2')->get_service_ids()===[1,2]);

echo "3. what a package may pay for\n";
$cart=new FakeCart([new FakeItem(1,30),new FakeItem(2,25),new FakeItem(3,40)]);
check('only listed services count', OsGiftCardsHelper::eligible_amount_for_cart(card('1,2'),$cart)===55.0);
check('nothing eligible', OsGiftCardsHelper::eligible_amount_for_cart(card('9'),$cart)===0.0);
check('unrestricted card has no eligible figure', OsGiftCardsHelper::eligible_amount_for_cart(card(''),$cart)===0.0);
$mixed=new FakeCart([new FakeItem(1,30),new FakeItem(1,0,false),new FakeItem(1,-5)]);
check('non-booking lines and negatives ignored', OsGiftCardsHelper::eligible_amount_for_cart(card('1'),$mixed)===30.0);

echo "4. credit applied\n";
check('plain card: lesser of balance and total', OsGiftCardsHelper::calculate_credit_to_apply(card('',100),95,$cart)===95.0);
check('plain card with small balance', OsGiftCardsHelper::calculate_credit_to_apply(card('',20),95,$cart)===20.0);
check('package pays only its services (total 95, eligible 55)', OsGiftCardsHelper::calculate_credit_to_apply(card('1,2',100),95,$cart)===55.0);
check('package capped by balance', OsGiftCardsHelper::calculate_credit_to_apply(card('1,2',40),95,$cart)===40.0);
check('package with nothing eligible pays nothing', OsGiftCardsHelper::calculate_credit_to_apply(card('9',100),95,$cart)===0.0);
check('no cart given: old behaviour', OsGiftCardsHelper::calculate_credit_to_apply(card('1',100),50)===50.0);
check('never negative', OsGiftCardsHelper::calculate_credit_to_apply(card('',100),-5,$cart)===0.0);

echo "5. offers\n";
$o=new OsGiftCardOfferModel(); $o->name='Yoga pack'; $o->price=45; $o->value=50; $o->service_ids='2, 1,1,zz'; $o->save();
check('offer list normalised on save', $o->service_ids==='2,1' && $o->get_service_ids()===[2,1]);
check('service names', $o->get_service_names()===['Vinyasa','Hatha']);
$p=new OsGiftCardOfferModel(); $p->name='Any'; $p->price=10; $p->value=10; $p->save();
check('no list stays empty', $p->service_ids==='' && $p->get_service_ids()===[]);
check('names text', OsGiftCardsHelper::service_names_text('1,3,99')==='Hatha, Pilates');

echo "\n$pass passed, $fail failed\n"; exit($fail?1:0);
