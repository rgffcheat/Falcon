<?php
date_default_timezone_set('Asia/Kolkata');
header('X-Frame-Options: DENY'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
// Railway ends HTTPS at its proxy
$railway=getenv('RAILWAY_ENVIRONMENT')!==false;
if(($_SERVER['HTTP_X_FORWARDED_PROTO']??'')==='https') $_SERVER['HTTPS']='on';
if($railway && !empty($_SERVER['HTTP_X_REAL_IP'])) $_SERVER['REMOTE_ADDR']=$_SERVER['HTTP_X_REAL_IP'];
session_set_cookie_params(['httponly'=>true,'samesite'=>'Strict','secure'=>!empty($_SERVER['HTTPS'])]);
session_start();
if(!is_dir(__DIR__.'/data')) mkdir(__DIR__.'/data',0700);
define('DB_FILE',__DIR__.'/data/panel2.sqlite');
$db=new PDO('sqlite:'.DB_FILE);
$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION); $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
$db->exec("PRAGMA busy_timeout=3000");
$db->exec("CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY,username TEXT UNIQUE,password TEXT,role TEXT,credits INTEGER DEFAULT 0,token TEXT,active INTEGER DEFAULT 1,fails INTEGER DEFAULT 0,locked INTEGER DEFAULT 0)");
$db->exec("CREATE TABLE IF NOT EXISTS keys(id INTEGER PRIMARY KEY,code TEXT UNIQUE,owner INTEGER,source TEXT,created INTEGER,expires INTEGER,state TEXT DEFAULT 'ok',device TEXT)");
$db->exec("CREATE TABLE IF NOT EXISTS hits(ip TEXT,t INTEGER)");
$db->exec("CREATE TABLE IF NOT EXISTS app_settings(k TEXT PRIMARY KEY,v TEXT NOT NULL)");
$db->exec("CREATE TABLE IF NOT EXISTS admin_devices(device_hash TEXT PRIMARY KEY,user_id INTEGER NOT NULL,approved_at INTEGER NOT NULL)");
$db->exec("CREATE TABLE IF NOT EXISTS admin_login_requests(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL,device_hash TEXT NOT NULL,request_hash TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'pending',created INTEGER NOT NULL,expires INTEGER NOT NULL,telegram_message INTEGER DEFAULT 0)");
$db->exec("CREATE INDEX IF NOT EXISTS idx_admin_req_status ON admin_login_requests(status,expires)");
q("INSERT OR IGNORE INTO app_settings(k,v) VALUES('security_chat_id','6739795427')");
q("INSERT OR IGNORE INTO app_settings(k,v) VALUES('backup_enabled','0')");
q("INSERT OR IGNORE INTO app_settings(k,v) VALUES('backup_interval','3600')");
q("INSERT OR IGNORE INTO app_settings(k,v) VALUES('backup_last','0')");
q("INSERT OR IGNORE INTO app_settings(k,v) VALUES('cron_secret',?)",[bin2hex(random_bytes(24))]);
function setting($k,$default=''){ $r=q("SELECT v FROM app_settings WHERE k=?",[$k])->fetchColumn(); return $r===false?$default:$r; }
function put_setting($k,$v){q("INSERT INTO app_settings(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v",[$k,(string)$v]);}
function telegram_token_encrypt($plain){
  $key=hash('sha256',(getenv('FALCON_ENCRYPTION_KEY')?:'falcon-local-'.DB_FILE),true); $iv=random_bytes(12); $tag='';
  $cipher=openssl_encrypt($plain,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag); if($cipher===false) throw new Exception('Unable to protect Telegram token.');
  return base64_encode($iv.$tag.$cipher);
}
function telegram_token_decrypt($blob){
  if(!$blob)return ''; $raw=base64_decode($blob,true); if($raw===false||strlen($raw)<29)return '';
  $key=hash('sha256',(getenv('FALCON_ENCRYPTION_KEY')?:'falcon-local-'.DB_FILE),true);
  return (string)(openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16))?:'');
}
function bot_token(){return telegram_token_decrypt(setting('telegram_token_enc',''));}
function tg_call($method,$data=[]){
  $t=bot_token(); if(!$t)return ['ok'=>false,'description'=>'Telegram bot token is not configured'];
  if(!function_exists('curl_init'))return ['ok'=>false,'description'=>'PHP cURL extension is required'];
  $ch=curl_init('https://api.telegram.org/bot'.$t.'/'.$method); curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$data,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20]);
  $raw=curl_exec($ch);$err=curl_error($ch);curl_close($ch);$out=json_decode((string)$raw,true);return is_array($out)?$out:['ok'=>false,'description'=>$err?:'Telegram request failed'];
}
function ensure_tg_webhook(){
  $secret=setting('telegram_webhook_secret',''); if(!$secret){$secret=bin2hex(random_bytes(24));put_setting('telegram_webhook_secret',$secret);}
  $base=(isset($_SERVER['HTTP_HOST'])?'https://'.$_SERVER['HTTP_HOST']:'');
  if($base && !setting('telegram_webhook_set','')){
    $r=tg_call('setWebhook',['url'=>$base.'/telegram.php','secret_token'=>$secret,'allowed_updates'=>json_encode(['callback_query'])]);
    if(!empty($r['ok']))put_setting('telegram_webhook_set','1');
  }
}
function maybe_auto_backup(){
  if(setting('backup_enabled','0')!=='1'||!bot_token()||!function_exists('curl_init')||!class_exists('CURLFile'))return;
  $interval=max(3600,min(2592000,(int)setting('backup_interval','3600')));$last=(int)setting('backup_last','0');
  if(time()-$last<$interval)return;
  // Claim the interval before sending, preventing parallel web workers from duplicate uploads.
  put_setting('backup_last',(string)time());
  $tmp=__DIR__.'/data/auto-'.bin2hex(random_bytes(5)).'.sqlite';
  try{$db->exec('VACUUM INTO '.$db->quote($tmp));$res=tg_call('sendDocument',['chat_id'=>setting('security_chat_id','6739795427'),'caption'=>'Falcon Cheats automatic database backup · '.date('Y-m-d H:i:s'),'document'=>new CURLFile($tmp,'application/vnd.sqlite3','falcon-backup-'.date('Y-m-d-His').'.sqlite')]);
    if(empty($res['ok'])){put_setting('backup_last',(string)(time()-$interval+300));error_log('Falcon Telegram backup failed: '.($res['description']??'unknown'));}
  }catch(Throwable $e){put_setting('backup_last',(string)(time()-$interval+300));error_log('Falcon backup error: '.$e->getMessage());}
  finally{if(is_file($tmp))@unlink($tmp);}
}

foreach(['users ADD deposit INTEGER DEFAULT 0','keys ADD note TEXT','keys ADD pass TEXT','keys ADD product INTEGER','keys ADD days INTEGER DEFAULT 0','keys ADD fails INTEGER DEFAULT 0','keys ADD locked INTEGER DEFAULT 0','users ADD unlimited INTEGER DEFAULT 0',"users ADD state TEXT DEFAULT 'ok'",'users ADD held_at INTEGER DEFAULT 0','keys ADD max_dev INTEGER DEFAULT 1'] as $c){try{$db->exec("ALTER TABLE $c");}catch(PDOException $x){}}
$db->exec("CREATE TABLE IF NOT EXISTS products(id INTEGER PRIMARY KEY,name TEXT UNIQUE,secret TEXT,active INTEGER DEFAULT 1)");
$db->exec("CREATE TABLE IF NOT EXISTS plans(id INTEGER PRIMARY KEY,product INTEGER,days INTEGER,price INTEGER,UNIQUE(product,days))");
$db->exec("CREATE TABLE IF NOT EXISTS devices(key_id INTEGER,device TEXT,at INTEGER,UNIQUE(key_id,device))");
$db->exec("INSERT OR IGNORE INTO devices SELECT id,device,created FROM keys WHERE device IS NOT NULL");
$db->exec("UPDATE keys SET device=NULL WHERE device IS NOT NULL");
// one product only
if(!q("SELECT COUNT(*) FROM products")->fetchColumn()) q("INSERT OR IGNORE INTO products(name,secret) VALUES('Falcon Cheats',?)",[bin2hex(random_bytes(16))]);
// first admin (change the password in Settings after the first login)
if(!q("SELECT COUNT(*) FROM users")->fetchColumn()) q("INSERT OR IGNORE INTO users(username,password,role,token) VALUES(?,?,'admin',?)",[getenv('ADMIN_USER')?:'RGCHEAT',password_hash(getenv('ADMIN_PASS')?:'731201',PASSWORD_DEFAULT),bin2hex(random_bytes(24))]);
function ic($n){$d=['key'=>'<circle cx="7" cy="17" r="4"/><path d="M10 14 20 4M16 8l3 3"/>','menu'=>'<path d="M4 6h16M4 12h16M4 18h16"/>','home'=>'<path d="M4 11 12 4l8 7v9H4z"/>','clock'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l4 2"/>','user'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21c1-9 15-9 16 0"/>','coin'=>'<path d="M3 7h18v12H3zM3 7l13-4v4M16 13h2"/>','code'=>'<path d="m8 7-5 5 5 5M16 7l5 5-5 5"/>'];return '<svg viewBox="0 0 24 24">'.$d[$n].'</svg>';}
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function q($s,$p=[]){global $db;$r=$db->prepare($s);$r->execute($p);return $r;}
// per-IP limit: 60 requests a minute
$ip=$_SERVER['REMOTE_ADDR']??'';
q("DELETE FROM hits WHERE t<?",[time()-60]); q("INSERT INTO hits VALUES(?,?)",[$ip,time()]);
if(q("SELECT COUNT(*) FROM hits WHERE ip=?",[$ip])->fetchColumn()>60){http_response_code(429);header('Retry-After: 60');exit('Too many requests. Wait a minute.');}
function token(){return $_SESSION['csrf']??=bin2hex(random_bytes(32));}
function csrf(){return '<input type="hidden" name="csrf" value="'.token().'">';}
function check_csrf(){if(!hash_equals(token(),(string)($_POST['csrf']??''))){http_response_code(403);exit('Session expired. Reload the page.');}}
function go($u){header("Location: $u");exit;}
function page_head($t,$c=''){echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($t).'</title><link rel="stylesheet" href="style.css"><body class="'.$c.'">';}
function status($k){
  static $o=[];
  $u=$o[$k['owner']]??=(q("SELECT state,held_at FROM users WHERE id=?",[$k['owner']])->fetch()?:['state'=>'ban','held_at'=>0]);
  if($k['state']!=='ok') return $k['state'];
  $frozen=$u['state']!=='ok';
  if($k['expires'] && $k['expires']<($frozen?$u['held_at']:time())) return 'expired';
  return $frozen?($u['state']==='ban'?'banned':'hold'):($k['expires']?'active':'unused');
}
// hold or ban freezes every key timer of a reseller; releasing gives the time back
function set_state($id,$new){
  $u=q("SELECT * FROM users WHERE id=? AND role='reseller'",[$id])->fetch(); if(!$u) return;
  $at=(int)$u['held_at'];
  if($new!=='ok' && $u['state']==='ok') $at=time();
  if($new==='ok' && $u['state']!=='ok'){ q("UPDATE keys SET expires=expires+? WHERE owner=? AND expires>?",[time()-$at,$id,$at]); $at=0; }
  q("UPDATE users SET state=?,held_at=? WHERE id=?",[$new,$at,$id]);
}
require __DIR__.'/gen.php';

// Opportunistic scheduler: also called by cron.php for reliable scheduled execution.
try { if (PHP_SAPI !== 'cli' && !str_ends_with(parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH)?:'', '/telegram.php')) maybe_auto_backup(); } catch (Throwable $e) { error_log('Falcon backup scheduler: '.$e->getMessage()); }
