<?php
// Email Templates module: variables, reminders, digest timing, event form choice.
// Runs against small in-memory stand-ins for WordPress and LatePoint (not inside either).
define('ABSPATH', '/');
define('DAY_IN_SECONDS', 86400);
define('LATEPOINT_PLUS_PLUGIN_PATH', dirname(__DIR__) . '/');
define('LATEPOINT_PLUS_VERSION', '1.2.0');
define('LATEPOINT_BOOKING_STATUS_APPROVED', 'approved'); define('LATEPOINT_BOOKING_STATUS_PENDING', 'pending');
define('LATEPOINT_EVENT_REGISTRATION_STATUS_CONFIRMED', 'confirmed');
define('LATEPOINT_JOB_STATUS_SCHEDULED', 'scheduled'); define('LATEPOINT_STATUS_ACTIVE', 'active');
define('LATEPOINT_DATETIME_DB_FORMAT', 'Y-m-d H:i:s'); define('LATEPOINT_AGENT_STATUS_ACTIVE', 'active');

$GLOBALS['__opt'] = ['time_format' => 'g:i a', 'date_format' => 'j F Y', 'admin_email' => 'admin@site.test'];
$GLOBALS['__now'] = strtotime('2026-12-15 12:00:00 UTC');
function __($s, $d = null) { return $s; } function esc_html__($s, $d = null) { return $s; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); } function esc_url($s) { return filter_var($s, FILTER_VALIDATE_URL) ? $s : ''; }
function get_option($k, $d = false) { return $GLOBALS['__opt'][$k] ?? $d; }
function update_option($k, $v, $a = null) { $GLOBALS['__opt'][$k] = $v; return true; }
function get_bloginfo($k) { return 'Test Site'; }
function wp_date($f, $ts = null) { return gmdate($f, $ts ?? $GLOBALS['__now']); }
function date_i18n($f, $t) { return gmdate($f, $t); }
function wp_json_encode($v) { return json_encode($v); }
function sanitize_email($e) { return filter_var(trim((string) $e), FILTER_VALIDATE_EMAIL) ?: ''; }
function apply_filters($n, $v) { return $v; } function add_action() {} function add_filter() {}
function wp_next_scheduled() { return true; } function wp_schedule_event() {}

class OsTimeHelper {
    static function get_wp_timezone_name() { return 'Europe/London'; }
    static function date_from_db($s, $format = false, $tz = 'UTC') { $d = new DateTime($s, new DateTimeZone('UTC')); $d->setTimezone(new DateTimeZone($tz)); return $format ? $d->format($format) : $d; }
    static function minutes_to_hours_and_minutes($m) { $h = intdiv($m, 60); return sprintf('%d:%02d %s', $h % 12 ?: 12, $m % 60, $h >= 12 ? 'pm' : 'am'); }
}
class OsSettingsHelper { static function get_readable_date_format() { return 'M j, Y'; } }
class OsUtilHelper { static function translate_months($s) { return $s; } static function is_on($v) { return $v === 'on'; } }
class OsReplacerHelper { static function escape_replacements(array $r) { return array_map(fn($v) => str_replace(['{{', '}}'], ['&#123;&#123;', '&#125;&#125;'], (string) $v), $r); } }
class OsWpDateTime extends DateTime {}

class Q { // minimal query stand-in: records conditions, returns fixtures
    public $where = []; public $rows;
    function __construct($rows) { $this->rows = $rows; }
    function where($w) { $this->where = $w; $GLOBALS['__lastq'] = $w; return $this; }
    function order_by($o) { return $this; } function set_limit($l) { return $this; }
    function get_results_as_models() { return $this->rows; }
}
class OsEventDateModel {
    public $id, $event_id, $start_datetime_utc, $end_datetime_utc;
    function __construct($id = 0) { if ($id && isset($GLOBALS['__dates'][$id])) foreach ($GLOBALS['__dates'][$id] as $k => $v) $this->$k = $v; }
    function get_formatted_date_range() { $s = OsTimeHelper::date_from_db($this->start_datetime_utc, 'M j, Y', 'Europe/London'); $e = OsTimeHelper::date_from_db($this->end_datetime_utc, 'M j, Y', 'Europe/London'); return $s === $e ? $s : "$s - $e"; }
    function get_formatted_time_range() { return OsTimeHelper::date_from_db($this->start_datetime_utc, 'g:i a', 'Europe/London') . ' - ' . OsTimeHelper::date_from_db($this->end_datetime_utc, 'g:i a', 'Europe/London'); }
}
class OsAgentModel { public $id, $first_name = '', $last_name = '', $email = '', $title = '', $bio = ''; public $services = [];
    function get_services() { return $this->services; } function get_avatar_url() { return 'https://x.test/a.png'; } }
class OsEventModel {
    public $id = 5, $summary = '', $online_url = '', $agent_id = 0, $start_datetime_utc, $end_datetime_utc; public $dates = []; public $meta = []; public $agent; public $address = ''; public $location_id = 0; public $location; public $explode = false;
    function get_dates() { return $this->dates; } function get_meta_by_key($k, $d = false) { return $this->meta[$k] ?? $d; }
    function get_agent() { return $this->agent; } function get_location() { if ($this->explode) throw new TypeError('boom'); return $this->location; }
}
function mkdate($id, $s, $e) { $d = new OsEventDateModel(); $d->id = $id; $d->event_id = 5; $d->start_datetime_utc = $s; $d->end_datetime_utc = $e; return $d; }

$base = __DIR__ . '/../lib/modules/email-templates/helpers/';
require $base . 'class-email-templates-helper.php';
require $base . 'class-email-templates-event-form-helper.php';
$H = 'OsPlusEmailTemplatesHelper';
$pass = 0; $fail = 0;
function ok($c, $m) { global $pass, $fail; if ($c) { $pass++; } else { $fail++; echo "FAIL: $m\n"; } }

echo "event dates\n";
$ev = new OsEventModel();
$ev->dates = [mkdate(1, '2026-12-10 09:00:00', '2026-12-10 17:00:00'), mkdate(2, '2026-12-20 09:00:00', '2026-12-22 17:00:00'), mkdate(3, '2027-01-05 18:00:00', '2027-01-05 20:00:00')];
$r = $H::event_replacements($ev, null, '2026-12-15 12:00:00');
ok($r['{{event_date_count}}'] === '3', 'three dates counted');
ok(substr_count($r['{{event_dates_list}}'], '<li') === 3, 'list has one item per date');
ok(strpos($r['{{event_dates_list}}'], 'Dec 20, 2026 - Dec 22, 2026, 9:00 am - 5:00 pm') !== false, 'multi-day range with time shown');
ok($r['{{event_dates_text}}'] === 'Dec 10, 2026, 9:00 am - 5:00 pm; Dec 20, 2026 - Dec 22, 2026, 9:00 am - 5:00 pm; Jan 5, 2027, 6:00 pm - 8:00 pm', 'one-line text joined with semicolons');
ok($r['{{event_first_date}}'] === 'Dec 10, 2026', 'first date');
ok($r['{{event_last_date}}'] === 'Jan 5, 2027' && $r['{{event_end_date}}'] === 'Jan 5, 2027', 'last and end date are the latest end');
ok($r['{{event_end_time}}'] === '8:00 pm', 'end time is the last date end time');
ok($r['{{event_next_date}}'] === 'Dec 20, 2026 - Dec 22, 2026, 9:00 am - 5:00 pm', 'next date skips the finished one');
ok($r['{{event_this_date}}'] === $r['{{event_next_date}}'], 'this date defaults to next');
$r2 = $H::event_replacements($ev, $ev->dates[2], '2026-12-15 12:00:00');
ok($r2['{{event_this_date}}'] === 'Jan 5, 2027, 6:00 pm - 8:00 pm', 'this date is the date a reminder is about');
$r3 = $H::event_replacements($ev, null, '2027-06-01 00:00:00');
ok($r3['{{event_next_date}}'] === 'Jan 5, 2027, 6:00 pm - 8:00 pm', 'all dates past: falls back to the last date');
// a date that is running now is still "next"
$r4 = $H::event_replacements($ev, null, '2026-12-21 10:00:00');
ok(strpos($r4['{{event_next_date}}'], 'Dec 20, 2026') === 0, 'a multi-day range in progress is still next');
// order of rows does not matter for last date
$ev2 = new OsEventModel(); $ev2->dates = [mkdate(9, '2027-01-05 18:00:00', '2027-01-05 20:00:00'), mkdate(8, '2026-12-10 09:00:00', '2026-12-10 17:00:00')];
ok($H::last_event_date($ev2->dates)->id === 9, 'last date found whatever the row order');
// legacy event without date rows
$ev3 = new OsEventModel(); $ev3->start_datetime_utc = '2026-12-30 10:00:00'; $ev3->end_datetime_utc = '2026-12-30 11:30:00';
$r5 = $H::event_replacements($ev3, null, '2026-12-15 12:00:00');
ok($r5['{{event_date_count}}'] === '1' && $r5['{{event_end_time}}'] === '11:30 am', 'event with no date rows uses its own start and end');
$ev4 = new OsEventModel();
$r6 = $H::event_replacements($ev4);
ok($r6['{{event_date_count}}'] === '0' && $r6['{{event_dates_list}}'] === '' && $r6['{{event_next_date}}'] === '', 'event with no dates at all: empty, no errors');

echo "escaping\n";
$ev->summary = 'Fun <b>day</b> {{customer_email}}'; $ev->online_url = 'https://meet.test/x?a=1&b=2'; $ev->location_id = 3; $ev->location = (object) ['full_address' => '1 High St & Co'];
$text = $H::replace_event_vars('S: {{event_summary}} U: {{event_online_url}} A: {{event_location_address}}', ['event_registration' => new class($ev) { public $e; function __construct($e) { $this->e = $e; } function get_event() { return $this->e; } }]);
ok(strpos($text, '&lt;b&gt;day&lt;/b&gt;') !== false, 'summary is HTML escaped');
ok(strpos($text, '{{customer_email}}') === false && strpos($text, '&#123;&#123;customer_email&#125;&#125;') !== false, 'a variable typed into a value is not re-expanded');
ok(strpos($text, 'A: 1 High St &amp; Co') !== false, 'address escaped');
ok(strpos($text, 'https://meet.test/x?a=1&b=2') !== false, 'online url kept as a URL');
ok($H::replace_event_vars('no vars here', []) === 'no vars here', 'text without event variables untouched');
ok($H::replace_event_vars('{{event_dates_list}}', ['customer' => 1]) === '{{event_dates_list}}', 'no event object: left as is');
$bad = new OsEventModel(); $bad->id = 0;
ok($H::replace_event_vars('{{event_date_count}}', ['event' => $bad]) === '{{event_date_count}}', 'unsaved event: left as is');
$withdate = $H::replace_event_vars('{{event_this_date}}', ['event' => $ev, 'event_date' => $ev->dates[0]]);
ok($withdate === 'Dec 10, 2026, 9:00 am - 5:00 pm', 'event_date in the vars drives {{event_this_date}}');
$wl = new class($ev) { public $e; function __construct($e) { $this->e = $e; } function get_event() { return $this->e; } };
ok($H::replace_event_vars('{{event_date_count}}', ['event_waiting_list_entry' => $wl]) === '3', 'works for waiting-list entries too');

echo "address and failures\n";
$e = new OsEventModel(); $e->location_id = 3; $e->location = (object) ['full_address' => null];
ok($H::location_address($e) === '', 'a location with no address saved gives an empty string (LatePoint itself fatals here)');
$e->location = (object) ['name' => 'Hall'];
ok($H::location_address($e) === '', 'location without the address property: empty');
$e->location = (object) ['full_address' => '2 Mill Rd']; $e->meta['location_text'] = 'Village hall';
ok($H::location_address($e) === '', 'typed location: no address');
unset($e->meta['location_text']); ok($H::location_address($e) === '2 Mill Rd', 'chosen location: its address');
$e->location_id = 0; ok($H::location_address($e) === '', 'no location chosen: empty');
$boom = new OsEventModel(); $boom->location_id = 3; $boom->explode = true;
ok($H::replace_event_vars('Where: {{event_location_address}}', ['event' => $boom]) === 'Where: {{event_location_address}}', 'an error while filling variables leaves the text alone instead of breaking checkout');
ok($H::replace_agent_vars('{{agent_services}}', new class { public $id = 1; function get_services() { throw new Error('x'); } }) === '{{agent_services}}', 'same for agent variables');

echo "organizer email\n";
$o = new OsEventModel(); ok($H::organizer_email($o) === '', 'nobody: empty');
$o->meta['organizer_email'] = 'typed@x.test'; ok($H::organizer_email($o) === 'typed@x.test', 'typed organizer email');
$ag = new OsAgentModel(); $ag->id = 2; $ag->email = 'agent@x.test'; $o->agent_id = 2; $o->agent = $ag;
ok($H::organizer_email($o) === 'agent@x.test', 'chosen agent email wins');

echo "agent variables\n";
class FakeBooking { public $service, $customer, $start; function __construct($s, $c, $st) { $this->service = (object) ['name' => $s]; $this->customer = (object) ['full_name' => $c]; $this->start = $st; } function get_nice_start_datetime($a = true, $b = true) { return $this->start; } }
class OsBookingModel { function where($w) { $GLOBALS['__bq'][] = $w; return new Q($GLOBALS['__bookings']); } }
$GLOBALS['__bookings'] = [new FakeBooking('Cut', 'Ann <x>', 'Dec 15, 2026, 2:00 pm'), new FakeBooking('Colour', 'Bob', 'Dec 16, 2026, 9:00 am')];
$agent = new OsAgentModel(); $agent->id = 7; $agent->title = 'Senior Stylist'; $agent->bio = "Line one\nLine {{x}}"; $agent->services = [(object) ['name' => 'Cut'], (object) ['name' => 'Colour']];
$GLOBALS['__bq'] = [];
$out = $H::replace_agent_vars('Hi {{agent_first_name}} {{agent_title}}', $agent);
ok($out === 'Hi {{agent_first_name}} Senior Stylist', 'only our variables replaced, core ones left for core');
ok(count($GLOBALS['__bq']) === 0, 'no booking query unless a booking variable is used');
$out = $H::replace_agent_vars('{{agent_bio}}|{{agent_services}}|{{agent_avatar_url}}', $agent);
ok($out === "Line one<br />\nLine &#123;&#123;x&#125;&#125;|Cut, Colour|https://x.test/a.png", 'bio keeps line breaks and is escaped; services joined; avatar url');
$out = $H::replace_agent_vars('{{agent_todays_bookings_count}} / {{agent_todays_bookings}}', $agent);
ok(strpos($out, '2 / ') === 0 && strpos($out, 'Ann &lt;x&gt;') !== false, 'bookings listed with escaped customer name');
$q = $GLOBALS['__bq'][0];
ok($q['agent_id'] === 7 && $q['status'] === ['approved', 'pending'], 'asks for this agent, approved and pending only');
ok($q['start_datetime_utc <'] > $q['start_datetime_utc >='] && strtotime($q['start_datetime_utc <']) - strtotime($q['start_datetime_utc >=']) <= 90000, "today's window is one day (allowing a DST day)");
$GLOBALS['__bq'] = []; $H::replace_agent_vars('{{agent_upcoming_bookings}}', $agent);
$q = $GLOBALS['__bq'][0]; $span = (strtotime($q['start_datetime_utc <']) - strtotime($q['start_datetime_utc >='])) / 86400;
ok($span >= 6.95 && $span <= 7.05, 'upcoming window is seven days');
$GLOBALS['__bookings'] = [];
ok(strpos($H::replace_agent_vars('{{agent_todays_bookings}}', $agent), 'No bookings.') !== false, 'empty list says so');
ok($H::replace_agent_vars('{{agent_title}}', null) === '{{agent_title}}', 'no agent: untouched');

echo "day bounds across the clock change\n";
$b0 = $H::day_bounds_utc(0, new DateTimeImmutable('2026-03-28 15:00:00', new DateTimeZone('Europe/London')));
$b1 = $H::day_bounds_utc(1, new DateTimeImmutable('2026-03-28 15:00:00', new DateTimeZone('Europe/London')));
$b2 = $H::day_bounds_utc(2, new DateTimeImmutable('2026-03-28 15:00:00', new DateTimeZone('Europe/London')));
ok($b0 === '2026-03-28 00:00:00' && $b1 === '2026-03-29 00:00:00' && $b2 === '2026-03-29 23:00:00', 'a local day is midnight to midnight in site time even when it is 23 hours long');

echo "course sessions\n";
class OsCourseModel { public $sessions = []; function get_sessions() { return $this->sessions; } }
function mksess($d, $t, $dur, $st = 'active') { return (object) ['session_date' => $d, 'start_time' => $t, 'duration' => $dur, 'status' => $st]; }
$course = new OsCourseModel(); $course->sessions = [mksess('2026-12-01', 600, 60), mksess('2026-12-08', 600, 60, 'cancelled'), mksess('2026-12-18', 840, 90), mksess('2026-12-22', 840, 90)];
$r = $H::course_replacements($course, '2026-12-15');
ok($r['{{course_session_count}}'] === '3', 'cancelled session not counted');
ok(substr_count($r['{{course_sessions_list}}'], '<li') === 3, 'list of live sessions');
ok(strpos($r['{{course_next_session}}'], '18 December 2026') === 0 && strpos($r['{{course_next_session}}'], '2:00 pm - 3:30 pm') !== false, 'next session is the first from today with its time range');
ok(strpos($r['{{course_first_session}}'], '1 December 2026') === 0 && strpos($r['{{course_last_session}}'], '22 December 2026') === 0, 'first and last');
$r = $H::course_replacements($course, '2027-01-01');
ok($r['{{course_next_session}}'] === '', 'course over: no next session');
ok($H::replace_course_vars('{{course_session_count}}', []) === '{{course_session_count}}', 'no booking: untouched');

echo "listing panel\n";
ob_start(); $H::output_available_vars(); $html = ob_get_clean();
foreach (array_merge(array_keys($H::event_variable_codes()), array_keys($H::agent_variable_codes()), array_keys($H::course_variable_codes())) as $code) {
    ok(strpos($html, $code) !== false, "listed: $code");
}
ok(substr_count($html, 'os-click-to-copy') === count($H::event_variable_codes()) + count($H::agent_variable_codes()) + count($H::course_variable_codes()), 'one copyable code per variable');
// every listed variable is actually replaced somewhere (no listed-but-dead variables)
$all_event = $H::event_replacements($ev, null, '2026-12-15 12:00:00');
ok(array_keys($all_event) == array_keys($H::event_variable_codes()), 'event listing and replacements cover the same variables');
$al = $H::replace_agent_vars(implode(' ', array_keys($H::agent_variable_codes())), $agent);
ok(strpos($al, '{{agent_') === false, 'every listed agent variable gets replaced');
$GLOBALS['__bookings'] = [];
$cl = $H::course_replacements($course, '2026-12-15');
ok(array_keys($cl) == array_keys($H::course_variable_codes()), 'course listing and replacements cover the same variables');

echo "event form choice\n";
$F = 'OsPlusEmailTemplatesEventFormHelper';
$p = $F::plan_changes(['lp_use_location_record' => 'on', 'lp_use_agent_record' => 'on', 'location_text' => 'old', 'organizer_name' => 'old']);
ok($p['clear_columns'] === [] && $p['meta'] === ['location_text' => '', 'organizer_name' => '', 'organizer_email' => ''], 'both on: typed text cleared, columns kept');
$p = $F::plan_changes(['lp_use_location_record' => 'off', 'lp_use_agent_record' => 'off', 'organizer_email' => 'o@x.test']);
ok($p['clear_columns'] === ['location_id', 'agent_id'] && $p['meta'] === ['organizer_email' => 'o@x.test'], 'both off: records cleared, typed organizer email kept');
$p = $F::plan_changes(['lp_use_agent_record' => 'off', 'organizer_email' => 'not an email']);
ok($p['meta']['organizer_email'] === '', 'an invalid typed email is not saved');
$p = $F::plan_changes(['lp_use_location_record' => 'on']);
ok($p['clear_columns'] === [] && !isset($p['meta']['organizer_name']), 'organizer untouched when only location posted');
$p = $F::plan_changes(['name' => 'Just a form from an old page']);
ok($p === ['clear_columns' => [], 'meta' => []], 'form without the switches changes nothing');
$e = new OsEventModel();
ok($F::location_uses_record($e, true) === true && $F::location_uses_record($e, false) === false, 'new event: record mode only when locations exist');
$e->meta['location_text'] = 'Village hall'; ok($F::location_uses_record($e, true) === false, 'typed location: typed mode');
$e2 = new OsEventModel(); $e2->meta['organizer_name'] = 'Sam'; ok($F::organizer_uses_record($e2, true) === false, 'typed organizer: typed mode');
$e3 = new OsEventModel(); $e3->agent_id = 4; ok($F::organizer_uses_record($e3, false) === true, 'chosen agent: record mode');

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
