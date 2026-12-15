<?php
// Customer calendar events: templates for the title / description, links, and the .ics rewrite.
require __DIR__.'/stubs2.php';
class OsSettingsHelper { static function get_settings_value($k,$d=''){ return $GLOBALS['__opt'][$k] ?? $d; } }
class OsRouterHelper { static function get_request_param($n,$d=false){ return $GLOBALS['__req'][$n] ?? $d; } }
class OsBookingHelper { static function get_booking_id_and_manage_ability_by_key($k){ return $GLOBALS['__keys'][$k] ?? false; } }
function sanitize_textarea_field($s){ return trim(strip_tags((string)$s)); } function wp_strip_all_tags($s){ return strip_tags((string)$s); }
class OsReplacerHelper { static function replace_all_vars($text,$vars){ $b=$vars['booking']; return str_replace(['{{service_name}}','{{agent_full_name}}','{{booking_code}}','{{customer_full_name}}'],[$b->service_name,$vars['agent']->full_name,$b->code,$vars['customer']->full_name],$text); } }
class FakeP { public $full_name; function __construct($n){ $this->full_name=$n; } }
class OsBookingModel { public $id,$service_name='Hatha, level 1',$code='BK-77',$customer,$agent; function __construct($id=false){ $this->id=$id; $this->customer=new FakeP('Ann Lee'); $this->agent=new FakeP('Bo Chan'); } function get_order(){ return null; } }
require __DIR__.'/../lib/modules/email-templates/helpers/class-email-templates-calendar-helper.php';
$H='OsPlusEmailTemplatesCalendarHelper';
$pass=0;$fail=0; function check($n,$c){ global $pass,$fail; if($c){$pass++;echo "  ok   $n\n";}else{$fail++;echo "  FAIL $n\n";} }
$ics="BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nLOCATION:1 High St\r\nDESCRIPTION:\r\nDTSTART:20270110T100000\r\nDTEND:20270110T110000\r\nSUMMARY:Appointment with Bo Chan for Hatha\r\nURL;VALUE=URI:https://x.test\r\nUID:abc\r\nEND:VEVENT\r\nEND:VCALENDAR";

echo "1. nothing set: nothing changes\n";
$b=new OsBookingModel(5);
check('no text', $H::render_for_booking($b)===['title'=>'','description'=>'']);
check('links untouched', $H::filter_link_params(['text'=>'Hatha'],'google',$b)===['text'=>'Hatha']);
check('ics untouched', $H::rewrite_ics($ics,['title'=>'','description'=>''])===$ics);

echo "2. templates filled for a booking\n";
$GLOBALS['__opt']['lpplus_calendar_title']='{{service_name}} with {{agent_full_name}}';
$GLOBALS['__opt']['lpplus_calendar_description']="Booking {{booking_code}}\nFor {{customer_full_name}}, see you soon";
$t=$H::render_for_booking($b);
check('title', $t['title']==='Hatha, level 1 with Bo Chan');
check('description keeps its lines', $t['description']==="Booking BK-77\nFor Ann Lee, see you soon");
check('new booking: nothing', $H::render_for_booking(new OsBookingModel(false))===['title'=>'','description'=>'']);
$GLOBALS['__opt']['lpplus_calendar_title']='<b>{{service_name}}</b><script>x</script>';
check('markup is stripped', strpos($H::get_title_template(),'<')===false);
$GLOBALS['__opt']['lpplus_calendar_title']=str_repeat('é',500);
check('title capped at 200 characters', mb_strlen($H::get_title_template())===200);
$GLOBALS['__opt']['lpplus_calendar_title']='{{service_name}} with {{agent_full_name}}';

echo "3. Google and Outlook links\n";
$g=$H::filter_link_params(['action'=>'TEMPLATE','text'=>'Hatha','dates'=>'x'],'google',$b);
check('google: text + details', $g['text']==='Hatha, level 1 with Bo Chan' && $g['details']==="Booking BK-77\nFor Ann Lee, see you soon" && $g['dates']==='x');
$o=$H::filter_link_params(['subject'=>'Hatha','startdt'=>'y'],'outlook',$b);
check('outlook: subject + body', $o['subject']==='Hatha, level 1 with Bo Chan' && isset($o['body']) && $o['startdt']==='y');
check('other types untouched', $H::filter_link_params(['a'=>1],'yahoo',$b)===['a'=>1]);
check('bad params untouched', $H::filter_link_params(null,'google',$b)===null);
$GLOBALS['__opt']['lpplus_calendar_description']='';
$g=$H::filter_link_params(['text'=>'Hatha'],'google',$b);
check('title only: no details added', $g['text']==='Hatha, level 1 with Bo Chan' && !isset($g['details']));
$GLOBALS['__opt']['lpplus_calendar_description']="Booking {{booking_code}}\nFor {{customer_full_name}}, see you soon";

echo "4. .ics file\n";
$out=$H::rewrite_ics($ics,$H::render_for_booking($b));
$lines=explode("\r\n",$out);
check('summary replaced, comma escaped', in_array('SUMMARY:Hatha\\, level 1 with Bo Chan',$lines,true));
check('description replaced, newline escaped', in_array('DESCRIPTION:Booking BK-77\\nFor Ann Lee\\, see you soon',$lines,true));
check('other lines untouched and in place', in_array('LOCATION:1 High St',$lines,true) && in_array('DTSTART:20270110T100000',$lines,true) && $lines[0]==='BEGIN:VCALENDAR' && end($lines)==='END:VCALENDAR' && count($lines)===count(explode("\r\n",$ics)));
$noDesc=str_replace("DESCRIPTION:\r\n","",$ics);
$out2=$H::rewrite_ics($noDesc,$H::render_for_booking($b)); $l2=explode("\r\n",$out2);
check('missing DESCRIPTION line is added inside the event', array_search('END:VEVENT',$l2)>array_search('DESCRIPTION:Booking BK-77\\nFor Ann Lee\\, see you soon',$l2));
check('title only leaves the description line alone', strpos($H::rewrite_ics($ics,['title'=>'T','description'=>'']),"DESCRIPTION:\r\n")!==false);
check('no event in the file: given up cleanly', $H::rewrite_ics("BEGIN:VCALENDAR\r\nEND:VCALENDAR",['title'=>'T','description'=>''])==='');
check('semicolons and backslashes escaped', $H::ics_escape("a;b\\c\r\nd")==='a\;b\\\\c\\nd');
$long='SUMMARY:'.str_repeat('é',60); $f=$H::fold($long);
check('long lines folded, no character split', max(array_map('strlen',explode("\r\n",$f)))<=75 && str_replace("\r\n ",'',$f)===$long);
check('short lines not folded', $H::fold('SUMMARY:Short')==='SUMMARY:Short');

echo "5. buffer callback\n";
$GLOBALS['__req']=['latepoint_booking_id'=>5];
check('customer download is rewritten', strpos($H::rewrite_ics_buffer($ics),'SUMMARY:Hatha\\, level 1 with Bo Chan')!==false);
$GLOBALS['__req']=['key'=>'good']; $GLOBALS['__keys']=['good'=>['booking_id'=>9,'for'=>'customer']];
check('manage link download is rewritten', strpos($H::rewrite_ics_buffer($ics),'with Bo Chan')!==false);
$GLOBALS['__req']=['key'=>'bad'];
check('unknown key: file passed through', $H::rewrite_ics_buffer($ics)===$ics);
$GLOBALS['__req']=['latepoint_booking_id'=>5];
check('an error page (not an .ics) passes through', $H::rewrite_ics_buffer('Not allowed')==='Not allowed');
check('empty output passes through', $H::rewrite_ics_buffer('')==='');

echo "\n$pass passed, $fail failed\n"; exit($fail?1:0);
