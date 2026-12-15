<?php
// Minimal WordPress / LatePoint stand-ins so the gift card logic can run against SQLite.
define('ABSPATH', '/');
define('DAY_IN_SECONDS', 86400);
define('LATEPOINT_PLUS_PLUGIN_PATH', dirname(__DIR__).'/');
define('LATEPOINT_STATUS_SUCCESS', 'success'); define('LATEPOINT_STATUS_ERROR', 'error');
define('LATEPOINT_TABLE_GIFT_CARDS', 'wp_latepoint_gift_cards');
define('LATEPOINT_TABLE_GIFT_CARD_TRANSACTIONS', 'wp_latepoint_gift_card_transactions');
define('LATEPOINT_TABLE_GIFT_CARD_PURCHASES', 'wp_latepoint_gift_card_purchases');
define('MINUTE_IN_SECONDS',60);
define('LATEPOINT_INVOICE_STATUS_PAID','paid');

$GLOBALS['__t'] = []; $GLOBALS['__now'] = time();
function get_transient($k){ return $GLOBALS['__t'][$k] ?? false; }
function set_transient($k,$v,$e=0){ $GLOBALS['__t'][$k]=$v; return true; }
function delete_transient($k){ $had=isset($GLOBALS['__t'][$k]); unset($GLOBALS['__t'][$k]); return $had; }
function sanitize_key($k){ return strtolower(preg_replace('/[^a-zA-Z0-9_\-]/','',(string)$k)); }
function sanitize_text_field($s){ return trim(strip_tags((string)$s)); }
function wp_unslash($s){ return $s; }
function wp_date($f,$ts=null){ return date($f, $ts??$GLOBALS['__now']); }
function current_time($t,$g=false){ return gmdate('Y-m-d H:i:s'); }
function wp_json_encode($v){return json_encode($v);}
function get_bloginfo($k){return 'Test Site';}
function wp_specialchars_decode($s){return $s;}
function is_email($e){return filter_var($e,FILTER_VALIDATE_EMAIL)?$e:false;}
function wp_mail($to,$sub,$body){ $GLOBALS['__mail'][]=[$to,$sub,$body]; return true;}
function home_url($p=''){return 'https://x.test'.$p;}
function add_query_arg($k,$v,$u){return $u.'?'.$k.'='.$v;}
function wp_generate_password($n,$a=true){return substr(str_repeat(md5(mt_rand()),4),0,$n);}
function date_i18n($f,$t){return date($f,$t);}
function mb_substr_stub(){}
class OsMoneyHelper{ static function format_price($v,$a=true,$b=true){return number_format((float)$v,2);}
  static function pad_to_db_format($a){ return number_format((float)$a,4,'.',''); }
  static function convert_amount_from_money_input_to_db_format($a){ $a=preg_replace('/[^-\\d.]+/','',$a); return self::pad_to_db_format($a); } }
function __($s,$d=null){ return $s; }
function esc_html__($s,$d=null){ return $s; }
function apply_filters($n,$v){ return $v; }
function do_action(){ }
function add_action(){} function add_filter(){}
function get_option($k,$d=false){ return $GLOBALS['__opt'][$k] ?? $d; }

class WPDB_Stub {
    public $pdo; public $insert_id=0; public $prefix='wp_';
    function __construct(){ $this->pdo=new PDO('sqlite::memory:'); $this->pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec("CREATE TABLE wp_latepoint_gift_cards (id INTEGER PRIMARY KEY AUTOINCREMENT, service_ids TEXT, code TEXT UNIQUE NOT NULL, name TEXT, initial_balance NUMERIC NOT NULL, current_balance NUMERIC NOT NULL, status TEXT NOT NULL DEFAULT 'active', customer_id INTEGER, expires_at TEXT, notes TEXT, kind TEXT NOT NULL DEFAULT 'gift', reminded_at TEXT, created_at TEXT, updated_at TEXT)");
        $this->pdo->exec("CREATE TABLE wp_latepoint_gift_card_purchases (id INTEGER PRIMARY KEY AUTOINCREMENT, service_ids TEXT, offer_id INTEGER, order_id INTEGER, invoice_id INTEGER, offer_name TEXT, buyer_name TEXT, buyer_email TEXT, recipient_name TEXT, recipient_email TEXT, message TEXT, deliver_on TEXT, delivered_at TEXT, view_token TEXT, price NUMERIC, value NUMERIC, valid_days INTEGER DEFAULT 0, gift_card_id INTEGER, status TEXT DEFAULT 'pending', created_at TEXT, updated_at TEXT)");
        $this->pdo->exec("CREATE TABLE wp_latepoint_gift_card_transactions (id INTEGER PRIMARY KEY AUTOINCREMENT, gift_card_id INTEGER NOT NULL, order_id INTEGER, customer_id INTEGER, amount NUMERIC NOT NULL, balance_before NUMERIC NOT NULL, balance_after NUMERIC NOT NULL, transaction_type TEXT NOT NULL, notes TEXT, created_at TEXT)");
    }
    function prepare($sql,...$args){ if(count($args)==1&&is_array($args[0]))$args=$args[0]; $i=0;
        $sql=str_replace('%%','\0PCT\0',$sql);
        $out=preg_replace_callback('/%[sdf]/',function($m)use(&$args,&$i){ $v=$args[$i++]; if($m[0]=='%d')return (string)(int)$v; if($m[0]=='%f')return (string)(float)$v; return $v===null?'NULL':$this->pdo->quote((string)$v);},$sql);
        return str_replace('\0PCT\0','%',$out); }
    function query($sql){ $u=strtoupper(trim($sql));
        if($u=='START TRANSACTION'){ if(!$this->pdo->inTransaction()) $this->pdo->beginTransaction(); return true; }
        if($u=='COMMIT'){ if($this->pdo->inTransaction()) $this->pdo->commit(); return true; }
        if($u=='ROLLBACK'){ if($this->pdo->inTransaction()) $this->pdo->rollBack(); return true; }
        return $this->pdo->exec($sql); }
    function get_row($sql){ $r=$this->pdo->query($sql)->fetch(PDO::FETCH_OBJ); return $r?:null; }
    function get_results($sql){ return $this->pdo->query($sql)->fetchAll(PDO::FETCH_OBJ); }
    function get_var($sql){ $r=$this->pdo->query($sql)->fetch(PDO::FETCH_NUM); return $r?$r[0]:null; }
    function insert($table,$data){ $cols=implode(',',array_keys($data)); $vals=implode(',',array_map(fn($v)=>$v===null?'NULL':$this->pdo->quote((string)$v),$data));
        $this->pdo->exec("INSERT INTO $table ($cols) VALUES ($vals)"); $this->insert_id=(int)$this->pdo->lastInsertId(); return 1; }
    function update($table,$data,$where){ $set=implode(',',array_map(fn($k,$v)=>"$k=".($v===null?'NULL':$this->pdo->quote((string)$v)),array_keys($data),$data)); $w=implode(' AND ',array_map(fn($k,$v)=>"$k=".$this->pdo->quote((string)$v),array_keys($where),$where)); return $this->pdo->exec("UPDATE $table SET $set WHERE $w"); }
}
$GLOBALS['wpdb']=new WPDB_Stub();

class OsModel { public $table_name; protected $_where=[]; protected $_limit=null;
    function __construct(){} 
    function load_by_id($id){ global $wpdb; $r=$wpdb->get_row("SELECT * FROM {$this->table_name} WHERE id=".(int)$id); if($r) foreach($r as $k=>$v) $this->$k=$v; return $this; }
    function where($w){ $c=clone $this; $c->_where=$w; return $c; }
    function set_limit($l){ return $this; }
    function order_by($o){ return $this; }
    function get_results_as_models(){ global $wpdb; $conds=[]; foreach($this->_where as $k=>$v) $conds[]="$k=".$wpdb->pdo->quote((string)$v);
        $r=$wpdb->get_row("SELECT * FROM {$this->table_name} WHERE ".implode(' AND ',$conds)." LIMIT 1"); $m=new static(); if($r) foreach($r as $k=>$v)$m->$k=$v; return $m; }
    function is_new_record(){ return empty($this->id); }
    function save(){ global $wpdb; if(method_exists($this,'before_save')) $this->before_save();
        if($this->is_new_record()){ $d=[]; foreach($this->params_to_save() as $p) if(isset($this->$p)) $d[$p]=$this->$p; $d['created_at']=gmdate('Y-m-d H:i:s'); $wpdb->insert($this->table_name,$d); $this->id=$wpdb->insert_id; if(method_exists($this,'after_create')) $this->after_create(); return true; }
        $d=[]; foreach($this->params_to_save() as $p) if($p!='id'&&isset($this->$p)) $d[$p]=$this->$p; $wpdb->update($this->table_name,$d,['id'=>$this->id]); return true; }
    function get_error_messages(){return [];}
    function delete(){ global $wpdb; $wpdb->query("DELETE FROM {$this->table_name} WHERE id=".(int)$this->id); return true; }
    function set_data($d){ foreach($d as $k=>$v) $this->$k=$v; }
}
function wp_rand($a,$b){ return random_int($a,$b); }
