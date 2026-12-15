<?php
define('ABSPATH','/');
function __($s,$d=null){return $s;} function absint($v){return abs((int)$v);} function sanitize_text_field($s){return trim(strip_tags((string)$s));}
function wp_json_encode($v){return json_encode($v);}
class WP_Error{ public $m; function __construct($c,$m){$this->m=$m;} } function is_wp_error($x){return $x instanceof WP_Error;}
class OsSettingsHelper{ static $s=[]; static function get_settings_value($k,$d=''){return self::$s[$k]??$d;} static function save_setting_by_name($k,$v){self::$s[$k]=$v;return true;}}
class OsMoneyHelper{ static function format_price($v,$a=true,$b=true){ return '£'.number_format((float)$v,2);} }
class OsServiceModel{ public $id,$name,$charge_amount,$price_min,$price_max,$category_id=3,$duration=60;
  function __construct($id=0){ $d=[1=>['Cut',100,100,100],2=>['Colour',50,40,60],0=>[null,0,0,0]][$id]??[null,0,0,0]; $this->id=$d[0]?$id:0; $this->name=$d[0]; $this->charge_amount=$d[1]; $this->price_min=$d[2]; $this->price_max=$d[3]; }
  function get_full_amount_for_duration($d){ return $this->charge_amount; } }
class OsBookingModel{ public $service_id,$agent_id,$location_id,$start_date,$start_time,$total_attendies=1,$duration=60; }
class OsBookingHelper{ static function calculate_full_amount_for_booking($b){ $s=new OsServiceModel($b->service_id); $a=$s->charge_amount;
  $a=OsPlusDynamicPricingMoneyHelper::calculate_full_amount_for_service($a,$b); $a=OsPlusDynamicPricingMoneyHelper::calculate_full_amount($a,$b); return $a; } }
$base=__DIR__.'/../lib/modules/dynamic-pricing/helpers/';
foreach(['helper','rules-helper','money-helper','preview-helper'] as $f) require $base.'class-dynamic-pricing-'.$f.'.php';
$pass=0;$fail=0;
function ok($c,$m){global $pass,$fail; if($c){$pass++;}else{$fail++;echo "FAIL: $m\n";}}
function save($rules){ $c=[]; foreach($rules as $k=>$r){ $x=OsPlusDynamicPricingHelper::sanitize_rule($k,$r); if($x)$c[$x['id']]=$x;} OsPlusDynamicPricingHelper::save_rules($c); }
function rule($id,$mod,$type,$amt,$conds=[],$extra=[]){ return array_merge(['id'=>$id,'name'=>"Rule $id",'enabled'=>'on','modifier'=>$mod,'modifier_type'=>$type,'modifier_amount'=>(string)$amt,'apply_to_full_amount'=>'on','modifier_target'=>'booking','conditions'=>$conds],$extra); }
function cond($t,$c,$v,$g='and'){return ['target'=>$t,'comparison'=>$c,'value'=>$v,'gate'=>$g];}
$P='OsPlusDynamicPricingPreviewHelper'; $svc1=new OsServiceModel(1); $svc2=new OsServiceModel(2);

echo "from price\n";
OsSettingsHelper::$s=[]; save([]);
ok($P::get_from_price($svc1)===null,'no rules: no from price');
save(['a'=>rule('a','-','percent',20,[cond('start_time','before','600')])]);
ok($P::get_from_price($svc1)==80.0,'conditional 20% off: from 80');
save(['a'=>rule('a','-','percent',20,[cond('start_time','before','600')]),'b'=>rule('b','-','fixed',30,[cond('start_date','on_a',['6','7'])])]);
ok($P::get_from_price($svc1)==70.0,'two possible discounts: the bigger one alone (70), never added (50)');
save(['a'=>rule('a','+','percent',20,[cond('start_time','after','1000')])]);
ok($P::get_from_price($svc1)===null,'surcharge only: nothing lower');
save(['a'=>rule('a','-','percent',10)]);
ok($P::get_from_price($svc1)==90.0,'unconditional 10% off is part of the price: from 90');
save(['a'=>rule('a','-','fixed',25,[cond('service','is','2')])]);
ok($P::get_from_price($svc1)===null,'rule for another service ignored');
ok($P::get_from_price($svc2)==15.0 || $P::get_from_price($svc2)==15,'rule for this service counts (price_min 40 - 25)');
save(['a'=>rule('a','-','fixed',500,[cond('agent','is','3')])]);
ok($P::get_from_price($svc1)==0.0,'never below zero');
save(['a'=>rule('a','-','percent',20,[cond('start_time','before','600')],['enabled'=>'off'])]);
ok($P::get_from_price($svc1)===null,'disabled rule ignored');
save(['a'=>rule('a','-','percent',20,[cond('start_time','before','600')],['apply_to_full_amount'=>'off'])]);
ok($P::get_from_price($svc1)===null,'deposit-only rule ignored');
save(['a'=>rule('a','-','percent',20,[cond('service','is','1'),cond('start_time','before','600')])]);
ok($P::get_from_price($svc1)==80.0,'service + time (and): possible');
save(['a'=>rule('a','-','percent',20,[cond('service','is','2'),cond('start_time','before','600')])]);
ok($P::get_from_price($svc1)===null,'service is another + anything (and): never');
save(['a'=>rule('a','-','percent',20,[cond('service','is','2'),cond('start_time','before','600','or')])]);
ok($P::get_from_price($svc1)==80.0,'service other OR time: possible');

echo "service tile filter\n";
save(['a'=>rule('a','-','percent',20,[cond('start_time','before','600')])]);
ok($P::filter_service_price('£100.00',$svc1)==='£100.00','off by default: untouched');
OsSettingsHelper::$s['latepoint_plus_dynamic_pricing_show_from_price']='on';
ok($P::filter_service_price('£100.00',$svc1)==='From £80.00','on: "From £80.00" for a single price');
ok($P::filter_service_price('£40.00',$svc2)!=='From £40.00','range service: no double "From"');
ok(strpos($P::filter_service_price('£40.00',$svc2),'From')===false,'range service has no From prefix (LatePoint adds Starts From)');
ok($P::filter_service_price('£5.00',new OsServiceModel(0))==='£5.00','free/unknown service untouched');

echo "price check\n";
save(['a'=>rule('a','-','percent',20,[cond('start_time','before','600')]),'b'=>rule('b','+','fixed',15,[cond('start_date','on_a',['6','7'])])]);
$r=$P::preview(['service_id'=>1,'date'=>'2026-12-19','time'=>'09:00','attendees'=>1]);
ok($r['base']==100 && count($r['lines'])==2 && $r['total']==95,'Saturday 09:00: -20 and +15 = 95');
ok($r['lines'][0]['amount']==-20 && $r['lines'][1]['amount']==15,'lines signed');
$r=$P::preview(['service_id'=>1,'date'=>'2026-12-21','time'=>'14:00']);
ok(count($r['lines'])==0 && $r['total']==100,'Monday 14:00: nothing applies');
$r=$P::preview(['service_id'=>1]);
ok(!$r['has_date'] && !$r['has_time'] && $r['total']==100,'no date or time flagged');
ok(is_wp_error($P::preview(['service_id'=>0])),'no service is an error');
$r=$P::preview(['service_id'=>1,'date'=>'bad','time'=>'25:99']);
ok(!$r['has_date'] && !$r['has_time'],'bad date/time ignored');
echo "dp preview: $pass passed, $fail failed\n"; exit($fail?1:0);
