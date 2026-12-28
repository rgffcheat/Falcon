<?php
require 'config.php';
header('Content-Type: application/json');
function out($ok,$x=[]){echo json_encode(['ok'=>$ok]+$x);exit;}
function in($n){return is_string($_POST[$n]??null)?trim($_POST[$n]):'';}
$a=in('action');
if($a==='login'||$a==='check'){ // used by your app or file
  $pr=q("SELECT * FROM products WHERE secret=? AND active=1",[in('app_secret')])->fetch(); if(!$pr) out(false,['error'=>'unknown app']);
  $k=q("SELECT * FROM keys WHERE code=? AND product=?",[in('username'),$pr['id']])->fetch(); $d=in('device');
  if(!$k||$d==='') out(false,['error'=>'wrong login']);
  if($k['locked']>time()) out(false,['error'=>'locked, try later']);
  if(!hash_equals((string)$k['pass'],in('password'))){
    $f=$k['fails']+1; q("UPDATE keys SET fails=?,locked=? WHERE id=?",[$f%5,$f>=5?time()+900:0,$k['id']]); out(false,['error'=>'wrong login']);
  }
  if(!in_array(status($k),['active','unused'])) out(false,['error'=>status($k)]);
  $has=(bool)q("SELECT 1 FROM devices WHERE key_id=? AND device=?",[$k['id'],$d])->fetchColumn();
  if(!$has){
    // check never adds a device, so a reset really logs the app out
    if($a==='check') out(false,['error'=>'logged out']);
    $max=(int)$k['max_dev'];
    $db->exec('BEGIN IMMEDIATE');
    $used=(int)q("SELECT COUNT(*) FROM devices WHERE key_id=?",[$k['id']])->fetchColumn();
    if($max>0 && $used>=$max){$db->exec('ROLLBACK'); out(false,['error'=>'max device reached']);}
    q("INSERT OR IGNORE INTO devices VALUES(?,?,?)",[$k['id'],$d,time()]);
    $db->exec('COMMIT');
  }
  // time starts at the first login
  q("UPDATE keys SET expires=?+days*86400 WHERE id=? AND expires=0",[time(),$k['id']]);
  $k=q("SELECT * FROM keys WHERE id=?",[$k['id']])->fetch();
  q("UPDATE keys SET fails=0 WHERE id=?",[$k['id']]);
  out(true,['product'=>$pr['name'],'expires'=>date('c',$k['expires'])]);
}
// reseller bot or website
$u=q("SELECT * FROM users WHERE token=? AND active=1 AND state='ok'",[in('token')])->fetch(); if(!$u||in('token')==='') out(false,['error'=>'bad token']);
if($a==='connect') out(true,['message'=>'Connected','user'=>$u['username'],'credits'=>($u['role']==='admin'||$u['unlimited'])?'unlimited':(int)$u['credits'],'products'=>catalog()]);
if($a==='create'){$r=make_keys($u,in('plan_id'),in('count')?:1,'API',in('username'),in('password'),in('devices')===''?1:in('devices')); isset($r['error'])?out(false,$r):out(true,$r);}
if($a==='reset'){
  $k=q("SELECT id FROM keys WHERE code=? AND (owner=? OR CAST(? AS INTEGER)=1)",[in('username'),$u['id'],(int)($u['role']==='admin')])->fetch();
  if($k) q("DELETE FROM devices WHERE key_id=?",[$k['id']]);
  $n=$k?1:0;
  out($n>0,$n?['message'=>'Device reset']:['error'=>'key not found']);
}
out(false,['error'=>'unknown action']);
