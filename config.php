<?php
date_default_timezone_set('Asia/Kolkata');
header('X-Frame-Options: DENY'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
// Railway ends HTTPS at its proxy
$railway=getenv('RAILWAY_ENVIRONMENT')!==false;
if(($_SERVER['HTTP_X_FORWARDED_PROTO']??'')==='https') $_SERVER['HTTPS']='on';
if($railway && !empty($_SERVER['HTTP_X_REAL_IP'])) $_SERVER['REMOTE_ADDR']=$_SERVER['HTTP_X_REAL_IP'];
session_set_cookie_params(['httponly'=>true,'samesite'=>'Strict','secure'=>!empty($_SERVER['HTTPS'])]);
if(PHP_SAPI!=='cli') session_start();
if(!is_dir(__DIR__.'/data')) mkdir(__DIR__.'/data',0700);
define('DB_FILE',__DIR__.'/data/panel2.sqlite');
$db=new PDO('sqlite:'.DB_FILE);
$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION); $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
$db->exec("PRAGMA busy_timeout=5000");
$db->exec("CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY,username TEXT UNIQUE,password TEXT,role TEXT,credits INTEGER DEFAULT 0,token TEXT,active INTEGER DEFAULT 1,fails INTEGER DEFAULT 0,locked INTEGER DEFAULT 0)");
$db->exec("CREATE TABLE IF NOT EXISTS keys(id INTEGER PRIMARY KEY,code TEXT UNIQUE,owner INTEGER,source TEXT,created INTEGER,expires INTEGER,state TEXT DEFAULT 'ok',device TEXT)");
$db->exec("CREATE TABLE IF NOT EXISTS hits(ip TEXT,t INTEGER)");
foreach(['users ADD deposit INTEGER DEFAULT 0','keys ADD note TEXT','keys ADD pass TEXT','keys ADD product INTEGER','keys ADD days INTEGER DEFAULT 0','keys ADD fails INTEGER DEFAULT 0','keys ADD locked INTEGER DEFAULT 0','users ADD unlimited INTEGER DEFAULT 0',"users ADD state TEXT DEFAULT 'ok'",'users ADD held_at INTEGER DEFAULT 0','keys ADD max_dev INTEGER DEFAULT 1'] as $c){try{$db->exec("ALTER TABLE $c");}catch(PDOException $x){}}
$db->exec("CREATE TABLE IF NOT EXISTS products(id INTEGER PRIMARY KEY,name TEXT UNIQUE,secret TEXT,active INTEGER DEFAULT 1)");
$db->exec("CREATE TABLE IF NOT EXISTS plans(id INTEGER PRIMARY KEY,product INTEGER,days INTEGER,price INTEGER,UNIQUE(product,days))");
$db->exec("CREATE TABLE IF NOT EXISTS devices(key_id INTEGER,device TEXT,at INTEGER,UNIQUE(key_id,device))");
$db->exec("INSERT OR IGNORE INTO devices SELECT id,device,created FROM keys WHERE device IS NOT NULL");
if($db->query("SELECT 1 FROM keys WHERE device IS NOT NULL LIMIT 1")->fetchColumn()) $db->exec("UPDATE keys SET device=NULL WHERE device IS NOT NULL");
$db->exec("CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY,v TEXT)");
$db->exec("CREATE TABLE IF NOT EXISTS admin_devices(id INTEGER PRIMARY KEY,uid INTEGER,hash TEXT,status TEXT,req TEXT,ua TEXT,ip TEXT,at INTEGER,UNIQUE(uid,hash))");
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
if(PHP_SAPI!=='cli' && q("SELECT COUNT(*) FROM hits WHERE ip=?",[$ip])->fetchColumn()>60){http_response_code(429);header('Retry-After: 60');exit('Too many requests. Wait a minute.');}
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
require __DIR__.'/tg.php';
require __DIR__.'/fampay.php';
$db->exec("CREATE TABLE IF NOT EXISTS topups(id INTEGER PRIMARY KEY,uid INTEGER,credits INTEGER,paise INTEGER,status TEXT,utr TEXT,created INTEGER,deadline INTEGER,paid_at INTEGER)");
$db->exec("CREATE TABLE IF NOT EXISTS paid_mails(k TEXT PRIMARY KEY)");
