<?php
// Reschedule limit: the setting, counting a customer's reschedules, and the gate in can_reschedule_booking().
require __DIR__.'/stubs2.php';
class OsSettingsHelper { static function get_settings_value($k,$d=''){ return $GLOBALS['__opt'][$k] ?? $d; } }
class OsRouterHelper { static function get_request_param($n,$d=false){ return $GLOBALS['__req'][$n] ?? $d; } }
class OsBookingHelper { static function get_booking_id_and_manage_ability_by_key($k){ return $GLOBALS['__keys'][$k] ?? false; } }
class FakeBooking { public $id=1,$start_date='2027-01-10',$start_time=600; public $meta=[];
  function get_meta_by_key($k,$d=false){ return $this->meta[$k] ?? $d; } function save_meta_by_key($k,$v){ $this->meta[$k]=$v; return true; } }
// Stand-in for core: the real method calls apply_filters() from inside OsCustomerHelper::can_reschedule_booking().
class OsCustomerHelper { static function can_reschedule_booking($booking){ return OsPlusRescheduleLimitHelper::filter_available(true); } }
require __DIR__.'/../lib/modules/reschedule-limit/helpers/class-reschedule-limit-helper.php';
$pass=0;$fail=0; function check($n,$c){ global $pass,$fail; if($c){$pass++;echo "  ok   $n\n";}else{$fail++;echo "  FAIL $n\n";} }

echo "1. the setting\n";
check('default is no limit', OsPlusRescheduleLimitHelper::get_limit()===0);
$GLOBALS['__opt']['lpplus_max_reschedules']='2'; check('reads 2', OsPlusRescheduleLimitHelper::get_limit()===2);
$GLOBALS['__opt']['lpplus_max_reschedules']='-4'; check('negative is no limit', OsPlusRescheduleLimitHelper::get_limit()===0);
$GLOBALS['__opt']['lpplus_max_reschedules']='5000'; check('capped at 99', OsPlusRescheduleLimitHelper::get_limit()===99);
$GLOBALS['__opt']['lpplus_max_reschedules']='abc'; check('junk is no limit', OsPlusRescheduleLimitHelper::get_limit()===0);

echo "2. limit reached\n";
$GLOBALS['__opt']['lpplus_max_reschedules']='2'; $b=new FakeBooking();
check('fresh booking is under the limit', !OsPlusRescheduleLimitHelper::limit_reached($b));
$b->meta['lpplus_reschedule_count']=1; check('one used of two', !OsPlusRescheduleLimitHelper::limit_reached($b));
$b->meta['lpplus_reschedule_count']=2; check('two used of two', OsPlusRescheduleLimitHelper::limit_reached($b));
$GLOBALS['__opt']['lpplus_max_reschedules']='0'; check('no limit never reached', !OsPlusRescheduleLimitHelper::limit_reached($b));
check('new booking has no count', OsPlusRescheduleLimitHelper::get_count(new class { public $id=null; })===0);

echo "3. which requests count\n";
$GLOBALS['__keys']=['custkey'=>['booking_id'=>1,'for'=>'customer'],'agentkey'=>['booking_id'=>1,'for'=>'agent']];
check('customer account', OsPlusRescheduleLimitHelper::is_customer_reschedule('customer_cabinet__process_reschedule_request'));
check('customer manage link', OsPlusRescheduleLimitHelper::is_customer_reschedule('manage_booking_by_key__process_reschedule_request','custkey'));
check('agent manage link is not counted', !OsPlusRescheduleLimitHelper::is_customer_reschedule('manage_booking_by_key__process_reschedule_request','agentkey'));
check('unknown key is not counted', !OsPlusRescheduleLimitHelper::is_customer_reschedule('manage_booking_by_key__process_reschedule_request','nope'));
check('no key is not counted', !OsPlusRescheduleLimitHelper::is_customer_reschedule('manage_booking_by_key__process_reschedule_request',''));
check('admin routes are not counted', !OsPlusRescheduleLimitHelper::is_customer_reschedule('bookings__update') && !OsPlusRescheduleLimitHelper::is_customer_reschedule(''));

echo "4. counting\n";
$GLOBALS['__req']=['route_name'=>'customer_cabinet__process_reschedule_request'];
$old=new FakeBooking(); $new=new FakeBooking(); $new->start_time=660;
OsPlusRescheduleLimitHelper::count_reschedule($new,$old); check('a move by the customer counts', $new->meta['lpplus_reschedule_count']===1);
OsPlusRescheduleLimitHelper::count_reschedule($new,$old); check('and again', $new->meta['lpplus_reschedule_count']===2);
$same=new FakeBooking(); OsPlusRescheduleLimitHelper::count_reschedule($same,new FakeBooking()); check('no move, no count', !isset($same->meta['lpplus_reschedule_count']));
$newdate=new FakeBooking(); $newdate->start_date='2027-01-11'; OsPlusRescheduleLimitHelper::count_reschedule($newdate,new FakeBooking()); check('a new date counts', $newdate->meta['lpplus_reschedule_count']===1);
$GLOBALS['__req']=['route_name'=>'bookings__update'];
$adm=new FakeBooking(); $adm->start_time=900; OsPlusRescheduleLimitHelper::count_reschedule($adm,new FakeBooking()); check('admin change is not counted', !isset($adm->meta['lpplus_reschedule_count']));
OsPlusRescheduleLimitHelper::count_reschedule(null,null); OsPlusRescheduleLimitHelper::count_reschedule(new FakeBooking(),null); check('missing arguments are ignored', true);

echo "5. the gate (read from the can_reschedule_booking frame)\n";
$GLOBALS['__opt']['lpplus_max_reschedules']='2';
$b=new FakeBooking(); $b->meta['lpplus_reschedule_count']=2;
check('limit reached: no when asked from can_reschedule_booking', OsCustomerHelper::can_reschedule_booking($b)===false);
$b2=new FakeBooking(); $b2->meta['lpplus_reschedule_count']=1;
check('limit not reached: still yes', OsCustomerHelper::can_reschedule_booking($b2)===true);
check('asked from somewhere else: left alone', OsPlusRescheduleLimitHelper::filter_available(true)===true);
check('already unavailable stays unavailable', OsPlusRescheduleLimitHelper::filter_available(false)===false);
$GLOBALS['__opt']['lpplus_max_reschedules']='0'; check('no limit: never interferes', OsCustomerHelper::can_reschedule_booking($b)===true);

echo "\n$pass passed, $fail failed\n"; exit($fail?1:0);
