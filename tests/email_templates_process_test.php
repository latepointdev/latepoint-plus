<?php
// Email Templates module: reminder scheduling per date, job veto, digest timing, templates, organizer stand-in.
define('ABSPATH', '/'); define('DAY_IN_SECONDS', 86400);
define('LATEPOINT_PLUS_PLUGIN_PATH', dirname(__DIR__) . '/'); define('LATEPOINT_PLUS_VERSION', '1.2.0');
define('LATEPOINT_EVENT_REGISTRATION_STATUS_CONFIRMED', 'confirmed'); define('LATEPOINT_JOB_STATUS_SCHEDULED', 'scheduled'); define('LATEPOINT_STATUS_ACTIVE', 'active');
define('LATEPOINT_DATETIME_DB_FORMAT', 'Y-m-d H:i:s'); define('LATEPOINT_AGENT_STATUS_ACTIVE', 'active');
$GLOBALS['__opt'] = ['admin_email' => 'admin@site.test']; $GLOBALS['__now_ts'] = time();
function __($s, $d = null) { return $s; }
function get_option($k, $d = false) { return $GLOBALS['__opt'][$k] ?? $d; } function update_option($k, $v, $a = null) { $GLOBALS['__opt'][$k] = $v; return true; }
function get_bloginfo($k) { return 'Test Site'; } function wp_json_encode($v) { return json_encode($v); }
function wp_date($f, $ts = null) { return gmdate($f, $ts ?? time()); }
function apply_filters($n, $v) { return $v; } function add_action() {} function add_filter() {} function wp_next_scheduled() { return true; } function wp_schedule_event() {}
class OsWpDateTime extends DateTime {}
class OsEmailHelper { static function get_email_layout($c) { return "<layout>$c</layout>"; } }
class OsProcessJobsHelper { static function should_modify_event_time($p, $o = false) {
    if (empty($p->time_offset['value']) || empty($p->time_offset['unit'])) return ''; $s = ($p->time_offset['before_after'] ?? 'after') == 'after' ? '+' : '-'; return $s . abs((int) $p->time_offset['value']) . ' ' . $p->time_offset['unit']; }
    static $created = []; static function create_jobs_for_process($p, $o) { self::$created[] = [$p->id, $o[0]['id']]; } }

class OsProcessJobModel {
    static $store = []; public $id, $process_id, $object_id, $object_model_type, $to_run_after_utc, $status, $settings, $process_info, $ran = false, $where = [];
    function where($w) { $c = new self(); $c->where = $w; return $c; }
    function get_results_as_models() { return array_values(array_filter(self::$store, fn($j) => $j->process_id == $this->where['process_id'] && $j->object_id == $this->where['object_id'] && $j->status == $this->where['status'])); }
    function save() { if (!$this->id) { $this->id = count(self::$store) + 1; self::$store[$this->id] = $this; } return true; }
    function run() { $this->ran = true; $this->status = 'completed'; }
    function get_original_process_attribute($a) { return json_decode($this->process_info, true)[$a] ?? 'n/a'; }
}
class FakeAction { public $id, $type = 'send_email', $status = 'active', $selected_data_objects, $prepared_data_for_run = []; function __construct($id) { $this->id = $id; }
    function prepare_data_for_run() { $this->prepared_data_for_run = ['to' => 'x', 'objects' => array_column($this->selected_data_objects, 'model')]; } }
class OsProcessModel { public $id, $event_type, $name = 'Reminder', $time_offset = [], $actions = [], $cond_ok = true; function build_from_json() {} function get_info() { return ['name' => $this->name, 'event_type' => $this->event_type]; }
    function check_if_objects_satisfy_trigger_conditions($o) { return $this->cond_ok; } }
class OsEventDateModel { public $id, $event_id, $start_datetime_utc, $end_datetime_utc; static $rows = [];
    function __construct($id = 0) { if ($id && isset(self::$rows[$id])) foreach (self::$rows[$id] as $k => $v) $this->$k = $v; } }
class OsEventRegistrationModel { public $id, $event_id, $status = 'confirmed'; public $event; static $rows = []; function __construct($id = 0) { if ($id && isset(self::$rows[$id])) foreach (self::$rows[$id] as $k => $v) $this->$k = $v; } function get_event() { return $this->event; } }
class OsAgentModel { public $id, $first_name = '', $last_name = '', $email = ''; }
class OsEventModel { public $id = 5, $agent_id = 0, $agent, $dates = [], $meta = []; function get_dates() { return $this->dates; } function get_meta_by_key($k, $d = false) { return $this->meta[$k] ?? $d; } function get_agent() { return $this->agent; } }

require __DIR__ . '/../lib/modules/email-templates/helpers/class-email-templates-helper.php';
require __DIR__ . '/../lib/modules/email-templates/helpers/class-email-templates-process-helper.php';
$P = 'OsPlusEmailTemplatesProcessHelper'; $pass = 0; $fail = 0;
function ok($c, $m) { global $pass, $fail; if ($c) { $pass++; } else { $fail++; echo "FAIL: $m\n"; } }
function fmt($ts) { return gmdate('Y-m-d H:i:s', $ts); }
function mkproc($id, $offset = []) { $p = new OsProcessModel(); $p->id = $id; $p->event_type = 'event_date_start'; $p->time_offset = $offset; $p->actions = [new FakeAction('a1')]; return $p; }
function mkdate($id, $start) { $d = new OsEventDateModel(); $d->id = $id; $d->event_id = 5; $d->start_datetime_utc = $start; $d->end_datetime_utc = $start; OsEventDateModel::$rows[$id] = (array) $d; return $d; }
function mkreg($id, $status = 'confirmed') { $r = new OsEventRegistrationModel(); $r->id = $id; $r->event_id = 5; $r->status = $status; OsEventRegistrationModel::$rows[$id] = ['id' => $id, 'event_id' => 5, 'status' => $status]; return $r; }
$now = time();

echo "one job per date\n";
$proc = mkproc(10, ['value' => 1, 'unit' => 'day', 'before_after' => 'before']); $reg = mkreg(100);
$d1 = mkdate(1, fmt($now + 5 * DAY_IN_SECONDS)); $d2 = mkdate(2, fmt($now + 9 * DAY_IN_SECONDS)); $d3 = mkdate(3, fmt($now + 30 * 3600));
ok($P::ensure_job($proc, $reg, $d1) === true, 'job for date 1');
ok($P::ensure_job($proc, $reg, $d2) === true, 'job for date 2 on the same registration is not blocked');
ok(count(OsProcessJobModel::$store) === 2, 'two jobs, one per date');
$j = OsProcessJobModel::$store[1]; $s = json_decode($j->settings, true);
ok($j->to_run_after_utc === fmt($now + 4 * DAY_IN_SECONDS), 'due one day before the date start');
ok($s['lp_event_date_id'] === 1 && $s['lp_event_date_start'] === $d1->start_datetime_utc, 'job remembers its date');
ok($s['action_data']['a1']['objects'] === ['event_registration', 'event_date'], 'the action was prepared with both the registration and the date');
ok($P::ensure_job($proc, $reg, $d1) === false && count(OsProcessJobModel::$store) === 2, 'running again does not duplicate');
ok($j->object_model_type === 'event_registration' && $j->object_id === 100 && $j->status === 'scheduled', 'job points at the registration');
ok($j->ran === false, 'a future reminder is left for cron');

echo "timing edge cases\n";
OsProcessJobModel::$store = [];
$dA = mkdate(11, fmt($now + 30 * 3600));
ok($P::ensure_job($proc, $reg, $dA) === true && end(OsProcessJobModel::$store)->ran === false, 'date in 30h, 1 day before: due in 6h, scheduled');
$dB = mkdate(12, fmt($now + 12 * 3600));
ok($P::ensure_job($proc, $reg, $dB) === false, 'date in 12h, 1 day before: the reminder time already passed, no job');
$dC = mkdate(13, fmt($now + DAY_IN_SECONDS - 120));
$before = count(OsProcessJobModel::$store);
ok($P::ensure_job($proc, $reg, $dC) === true && end(OsProcessJobModel::$store)->ran === true, 'due 2 minutes ago (inside the 5 minute buffer): sent straight away');
$condfail = mkproc(11, ['value' => 1, 'unit' => 'day', 'before_after' => 'before']); $condfail->cond_ok = false;
ok($P::ensure_job($condfail, $reg, mkdate(14, fmt($now + 9 * DAY_IN_SECONDS))) === false, 'trigger conditions not met: no job');
$after = mkproc(12, ['value' => 2, 'unit' => 'hours', 'before_after' => 'after']);
$dD = mkdate(15, fmt($now + 3 * DAY_IN_SECONDS)); $P::ensure_job($after, $reg, $dD);
ok(end(OsProcessJobModel::$store)->to_run_after_utc === fmt($now + 3 * DAY_IN_SECONDS + 7200), '"after" offset is added to the date start');
$none = mkproc(13); $dE = mkdate(16, fmt($now + 4 * DAY_IN_SECONDS)); $P::ensure_job($none, $reg, $dE);
ok(end(OsProcessJobModel::$store)->to_run_after_utc === $dE->start_datetime_utc, 'no offset: due at the date start');
ok($P::due_time($proc, mkdate(17, '')) === null, 'a date with no start gives no job');

echo "scheduling for a registration\n";
OsProcessJobModel::$store = [];
$ev = new OsEventModel(); $ev->dates = [mkdate(21, fmt($now + 5 * DAY_IN_SECONDS)), mkdate(22, fmt($now + 7 * DAY_IN_SECONDS)), mkdate(23, fmt($now + 9 * DAY_IN_SECONDS))];
$reg = mkreg(200); $reg->event = $ev;
// active_processes is a DB call; give the helper a subclass-free way: call the loop pieces directly
$count = 0; foreach ($ev->dates as $d) { if ($P::ensure_job($proc, $reg, $d)) $count++; }
ok($count === 3, 'three dates, three reminders for one registration');
$count = 0; foreach ($ev->dates as $d) { if ($P::ensure_job($proc, $reg, $d)) $count++; }
ok($count === 0, 'a second pass (maintenance run) creates nothing new');

echo "job veto\n";
$job = OsProcessJobModel::$store[1]; $job->process_info = json_encode(['event_type' => 'event_date_start']);
OsEventRegistrationModel::$rows[200] = ['id' => 200, 'event_id' => 5, 'status' => 'confirmed'];
ok($P::maybe_veto_job([], $job) === [], 'confirmed registration and unchanged date: runs');
OsEventRegistrationModel::$rows[200]['status'] = 'cancelled';
$v = $P::maybe_veto_job([], $job); ok($v['should_run'] === false, 'cancelled registration: skipped');
OsEventRegistrationModel::$rows[200]['status'] = 'confirmed';
OsEventDateModel::$rows[21]['start_datetime_utc'] = fmt($now + 6 * DAY_IN_SECONDS);
$v = $P::maybe_veto_job([], $job); ok($v['should_run'] === false, 'date moved after the job was made: skipped');
unset(OsEventDateModel::$rows[21]);
$v = $P::maybe_veto_job([], $job); ok($v['should_run'] === false, 'date removed: skipped');
$other = new OsProcessJobModel(); $other->process_info = json_encode(['event_type' => 'booking_start']);
ok($P::maybe_veto_job(['x' => 1], $other) === ['x' => 1], 'other kinds of job are never touched');
$v = $P::maybe_veto_job(['reason' => 'kept'], $job); ok(($v['reason'] ?? '') !== '' , 'veto carries a reason');

echo "daily digest timing\n";
ok($P::digest_hour() === 7, 'digest goes out at 7 by default');
ok($P::digest_is_due(6, '2026-12-15', '') === false, 'before 7: not yet');
ok($P::digest_is_due(7, '2026-12-15', '') === true, 'at 7: due');
ok($P::digest_is_due(15, '2026-12-15', '2026-12-14') === true, 'later in the day if cron was late: still due');
ok($P::digest_is_due(15, '2026-12-15', '2026-12-15') === false, 'already sent today: not again');
ok($P::digest_is_due(0, '2026-12-16', '2026-12-15') === false, 'new day but before 7: not yet');

echo "never breaks checkout\n";
class ThrowingReg { public $event_id = 5; public $status = 'confirmed'; function get_event() { throw new TypeError('boom'); } }
$P::handle_registration_created(new ThrowingReg()); ok(true, 'an error while scheduling reminders is swallowed');
$bad = new class { function get_event() { throw new Error('x'); } };
$out = $P::prepare_replacement_vars(['event_registration' => $bad], [], []);
ok($out === ['event_registration' => $bad], 'an error while finding the organizer leaves the variables as they were');
ok($P::add_templates([['id' => 'core']], 'send_email', new class { function get_contents($f) { throw new Error('x'); } }) === [['id' => 'core']], 'an error while loading templates keeps the existing ones');

echo "organizer as agent\n";
$e = new OsEventModel(); $a = new OsAgentModel(); $a->id = 3; $a->email = 'real@x.test'; $e->agent_id = 3; $e->agent = $a;
ok($P::agent_for_event($e) === $a, 'chosen agent is used as is');
$e = new OsEventModel(); $e->meta = ['organizer_name' => 'Sam Typed', 'organizer_email' => 'sam@x.test'];
$s = $P::agent_for_event($e); ok($s->first_name === 'Sam Typed' && $s->email === 'sam@x.test', 'typed organizer becomes a stand-in with the typed name and email');
$e = new OsEventModel(); $e->meta = ['organizer_name' => 'Sam Typed'];
ok($P::agent_for_event($e)->email === 'admin@site.test', 'typed organizer with no email: the site admin');
$e = new OsEventModel(); $s = $P::agent_for_event($e);
ok($s->first_name === 'Test Site' && $s->email === 'admin@site.test', 'no organizer at all: the site name and admin email');
$vars = $P::prepare_replacement_vars(['event_registration' => (function () { $r = new OsEventRegistrationModel(); $r->event = new OsEventModel(); return $r; })()], [], []);
ok(!empty($vars['agent']), 'event emails get {{agent_*}}');
$real = new OsAgentModel(); $real->id = 9; $vars = $P::prepare_replacement_vars(['agent' => $real, 'event_registration' => 1], [], []);
ok($vars['agent'] === $real, 'an agent already in the vars is never replaced');
$d = mkdate(30, '2026-12-20 10:00:00');
$vars = $P::prepare_replacement_vars(['customer' => 1], [['model' => 'event_date', 'id' => 30, 'model_ready' => $d]], []);
ok($vars['event_date'] === $d, 'the date being reminded about reaches the template');

echo "triggers and templates\n";
ok(in_array('event_date_start', $P::add_process_event_types([])) && in_array('agent_daily_digest', $P::add_process_event_types([])), 'both triggers registered');
$n = $P::add_process_event_names([]); ok(isset($n['event_date_start'], $n['agent_daily_digest']), 'both triggers named');
$po = new OsProcessModel(); $po->event_type = 'event_date_start'; ok($P::set_object_model_type(null, $po, []) === 'event_registration', 'reminder works on a registration');
$po->event_type = 'agent_daily_digest'; ok($P::set_object_model_type(null, $po, []) === 'agent', 'digest works on an agent');
ok($P::set_event_time_utc(null, $po, []) instanceof DateTime, 'digest runs now');
$po->event_type = 'booking_start'; ok($P::set_object_model_type('booking', $po, []) === 'booking' && $P::set_event_time_utc(null, $po, []) === null, 'other triggers untouched');
class FakeFs { function get_contents($f) { return file_exists($f) ? file_get_contents($f) : false; } }
$t = $P::add_templates([['id' => 'core']], 'send_email', new FakeFs());
$ids = array_column($t, 'id');
foreach (['plus_event_registration_created__all_dates__to_customer', 'plus_event_registration_created__to_agent', 'plus_event_registration_cancelled__to_agent', 'plus_event_date_start__to_customer', 'plus_event_date_start__to_agent', 'plus_agent_daily_digest__to_agent'] as $id) ok(in_array($id, $ids), "template $id offered");
ok($ids[0] === 'core', 'existing templates kept');
foreach ($t as $row) { if ($row['id'] === 'core') continue; ok(strpos($row['content'], '<layout>') === 0 && strlen($row['content']) > 80, "{$row['id']}: has real content"); ok(in_array($row['to_user_type'], ['agent', 'customer']), "{$row['id']}: user type"); }
ok($P::add_templates([], 'send_sms', new FakeFs()) === [], 'other action types untouched');
// every {{variable}} used in a shipped template is a variable LatePoint, Pro or this module defines
$known = array_merge(array_keys(OsPlusEmailTemplatesHelper::event_variable_codes()), array_keys(OsPlusEmailTemplatesHelper::agent_variable_codes()),
    ['{{customer_full_name}}', '{{customer_email}}', '{{customer_phone}}', '{{agent_first_name}}', '{{agent_full_name}}', '{{agent_email}}', '{{event_name}}', '{{event_location_name}}', '{{event_organizer_name}}', '{{registration_code}}', '{{ticket_count}}']);
foreach (glob(__DIR__ . '/../lib/modules/email-templates/views/mailers/*/*.html') as $f) {
    preg_match_all('/\{\{[a-z_]+\}\}/', file_get_contents($f), $m);
    foreach (array_unique($m[0]) as $var) ok(in_array($var, $known), basename($f) . " uses a known variable $var");
}

echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
