<?php
define('ABSPATH','/');
function __($s,$d=null){return $s;} function absint($v){return abs((int)$v);} function sanitize_text_field($s){return trim(strip_tags((string)$s));}
function wp_json_encode($v){return json_encode($v);} function esc_html($s){return htmlspecialchars($s);}
class OsSettingsHelper{ static $s=[]; static function get_settings_value($k,$d=''){return self::$s[$k]??$d;} static function save_setting_by_name($k,$v){self::$s[$k]=$v;return true;}}
class OsServiceModel{ public $charge_amount=100; public $category_id=3; function __construct($id=0){ $this->charge_amount=[1=>100,2=>50][$id]??100; } }
$base=__DIR__.'/../lib/modules/dynamic-pricing/helpers/';
require $base.'class-dynamic-pricing-helper.php'; require $base.'class-dynamic-pricing-rules-helper.php'; require $base.'class-dynamic-pricing-money-helper.php';
$pass=0;$fail=0;
function ok($c,$m){global $pass,$fail; if($c){$pass++;}else{$fail++;echo "FAIL: $m\n";}}
function eq($a,$b,$m){ ok(abs((float)$a-(float)$b)<0.0001,"$m (got $a, want $b)"); }
function booking($o=[]){ $b=new stdClass; $b->service_id=1;$b->agent_id=7;$b->location_id=2;$b->start_date='2026-12-19';$b->start_time=540;$b->end_time=600;$b->total_attendies=1;$b->duration=60; foreach($o as $k=>$v)$b->$k=$v; return $b; }
function save($rules){ $c=[]; foreach($rules as $k=>$r){ $x=OsPlusDynamicPricingHelper::sanitize_rule($k,$r); if($x)$c[$x['id']]=$x;} OsPlusDynamicPricingHelper::save_rules($c); }

// sanitize
$x=OsPlusDynamicPricingHelper::sanitize_rule('r1',['name'=>'<b>Peak</b><script>','enabled'=>'on','modifier'=>'*','modifier_type'=>'weird','modifier_amount'=>'-25','modifier_target'=>'x','apply_to_full_amount'=>'on','conditions'=>['c1'=>['target'=>'nope'],'c2'=>['target'=>'agent','comparison'=>'is','value'=>'7abc'],'c3'=>['target'=>'start_date','comparison'=>'on_a','value'=>['6','7','9','x']]]]);
ok($x['name']==='Peak','name stripped'); ok($x['modifier']==='+','bad modifier->+'); ok($x['modifier_type']==='fixed','bad type'); eq($x['modifier_amount'],0,'negative amount to 0 (minus removed->25?)');
OsPlusDynamicPricingHelper::sanitize_rule('r',['modifier_amount'=>'-25']);
ok(!isset($x['conditions']['c1']),'bad target condition dropped'); ok($x['conditions']['c2']['value']==='7','agent id absint'); ok($x['conditions']['c3']['value']===['6','7'],'weekdays filtered');
$y=OsPlusDynamicPricingHelper::sanitize_rule('r2',['modifier'=>'-','modifier_type'=>'percent','modifier_amount'=>'250','enabled'=>'on']);
eq($y['modifier_amount'],100,'percent decrease capped at 100'); ok($y['apply_to_full_amount']==='off','unset toggle off');
ok(OsPlusDynamicPricingHelper::sanitize_rule('../x',['id'=>'..'])===null,'bad id rejected');

// fixed +10 on full amount
save(['a'=>['id'=>'a','enabled'=>'on','modifier'=>'+','modifier_type'=>'fixed','modifier_amount'=>'10','apply_to_full_amount'=>'on','modifier_target'=>'booking']]);
$b=booking(); eq(OsPlusDynamicPricingMoneyHelper::calculate_full_amount(100,$b),110,'fixed +10');
// double filter guard: second call with output of first for same booking must not re-apply
eq(OsPlusDynamicPricingMoneyHelper::calculate_full_amount(110,$b),110,'second filter does not apply again');
// fresh calc from base for the same booking still works
eq(OsPlusDynamicPricingMoneyHelper::calculate_full_amount(100,$b),110,'recalc from base applies again');
// deposit not touched
eq(OsPlusDynamicPricingMoneyHelper::calculate_deposit_amount(30,booking()),30,'deposit unaffected when flag off');
// service-target full amount not applied by booking-level, applied by service-level
save(['s'=>['id'=>'s','enabled'=>'on','modifier'=>'+','modifier_type'=>'percent','modifier_amount'=>'10','apply_to_full_amount'=>'on','modifier_target'=>'service']]);
$b=booking(); eq(OsPlusDynamicPricingMoneyHelper::calculate_full_amount(100,$b),100,'service rule not applied at booking level');
eq(OsPlusDynamicPricingMoneyHelper::calculate_full_amount_for_service(100,$b),110,'service rule applied at service level (10% of 100)');
// percent uses service base, not running amount
save(['p'=>['id'=>'p','enabled'=>'on','modifier'=>'+','modifier_type'=>'percent','modifier_amount'=>'10','apply_to_full_amount'=>'on','modifier_target'=>'booking']]);
$b=booking(); eq(OsPlusDynamicPricingMoneyHelper::calculate_full_amount(150,$b),160,'percent of service price (100) not of 150');
eq(OsPlusDynamicPricingMoneyHelper::calculate_rule_amount(OsPlusDynamicPricingHelper::get_rule('p'),$b),10,'display amount equals charge');
// decrease cannot go below 0
save(['d'=>['id'=>'d','enabled'=>'on','modifier'=>'-','modifier_type'=>'fixed','modifier_amount'=>'500','apply_to_full_amount'=>'on']]);
eq(OsPlusDynamicPricingMoneyHelper::calculate_full_amount(100,booking()),0,'floor at 0');
// per attendee
save(['m'=>['id'=>'m','enabled'=>'on','modifier'=>'+','modifier_type'=>'fixed','modifier_amount'=>'5','modifier_multiplier'=>'booking__total_attendies','apply_to_full_amount'=>'on']]);
eq(OsPlusDynamicPricingMoneyHelper::calculate_full_amount(100,booking(['total_attendies'=>4])),120,'per attendee x4');
// disabled rule
save(['e'=>['id'=>'e','enabled'=>'off','modifier'=>'+','modifier_amount'=>'99','apply_to_full_amount'=>'on']]);
eq(OsPlusDynamicPricingMoneyHelper::calculate_full_amount(100,booking()),100,'disabled rule ignored');

// conditions
$R='OsPlusDynamicPricingRulesHelper';
function cond($t,$c,$v,$g='and'){return ['target'=>$t,'comparison'=>$c,'value'=>$v,'gate'=>$g];}
ok($R::evaluate_conditions([cond('agent','is','7')],booking()),'agent is');
ok(!$R::evaluate_conditions([cond('agent','not','7')],booking()),'agent not');
ok($R::evaluate_conditions([cond('start_date','on_a',['6','7'])],booking()),'2026-12-19 is Saturday');
ok(!$R::evaluate_conditions([cond('start_date','not_on_a',['6'])],booking()),'not on saturday false');
ok($R::evaluate_conditions([cond('start_date','between',['start'=>'2026-12-18','end'=>'2026-12-20'])],booking()),'date between');
ok($R::evaluate_conditions([cond('start_date','between',['start'=>'2026-12-19','end'=>'2026-12-19'])],booking()),'date between inclusive same day');
ok(!$R::evaluate_conditions([cond('start_date','between',['start'=>'2026-12-20','end'=>''])],booking()),'open-ended range does not match everything');
ok($R::evaluate_conditions([cond('start_date','is','2026-12-19')],booking()),'date is');
ok($R::evaluate_conditions([cond('start_date','after','2026-12-01')],booking()),'date after');
ok($R::evaluate_conditions([cond('start_time','between',['start'=>'480','end'=>'600'])],booking()),'time between');
ok($R::evaluate_conditions([cond('start_time','before','600')],booking(['start_time'=>0])),'midnight booking matches before 10:00');
ok($R::evaluate_conditions([cond('start_time','is','0')],booking(['start_time'=>0])),'midnight is 0');
ok(!$R::evaluate_conditions([cond('start_time','after','600')],booking()),'time after false');
ok($R::evaluate_conditions([cond('total_attendees','gte','2')],booking(['total_attendies'=>3])),'attendees gte');
ok(!$R::evaluate_conditions([cond('total_attendees','lt','2')],booking(['total_attendies'=>3])),'attendees lt');
ok($R::evaluate_conditions([cond('service','is','1'),cond('agent','is','9','or')],booking()),'AND then OR: true or ...');
ok(!$R::evaluate_conditions([cond('service','is','1'),cond('agent','is','9','and')],booking()),'AND false');
ok($R::evaluate_conditions([cond('service_category','is','3')],booking()),'category is');
ok(!$R::evaluate_conditions([cond('agent','is','')],booking(['agent_id'=>null])),'null never matches');
// value sanitiser
ok($R::sanitize_condition_value('start_time','between',['start'=>'-5','end'=>'99999'])===['start'=>'5','end'=>'1440'],'time clamp');
ok($R::sanitize_condition_value('total_attendees','gte','12abc')==='12','numeric');
echo "dp: $pass passed, $fail failed\n";
