<?php
require 'config.php';
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-Token');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok'=>false,'error'=>'Use POST']); exit; }
$raw=file_get_contents('php://input');
$json=json_decode($raw,true);
$input=is_array($json)?$json:$_POST;
// Also accept a Bearer token so integrations can keep credentials in headers.
$auth=$_SERVER['HTTP_AUTHORIZATION']??'';
if (preg_match('/^Bearer\s+(.+)$/i',$auth,$m)) $input['token']=$input['token']??trim($m[1]);
$input['token']=$input['token']??($_SERVER['HTTP_X_API_TOKEN']??'');
function val($n,$default=''){global $input;return is_scalar($input[$n]??null)?trim((string)$input[$n]):$default;}
function out($ok,$x=[],$code=200){http_response_code($code);echo json_encode(['ok'=>$ok]+$x,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);exit;}
$a=val('action');

// App authentication: timer starts atomically on the first successful device login.
if($a==='login'||$a==='check'){
  $pr=q("SELECT * FROM products WHERE secret=? AND active=1",[val('app_secret')])->fetch();
  if(!$pr) out(false,['error'=>'unknown app'],401);
  $k=q("SELECT * FROM keys WHERE code=? AND product=?",[val('username'),$pr['id']])->fetch();
  $d=val('device');
  if(!$k||$d==='') out(false,['error'=>'wrong login'],401);
  if($k['locked']>time()) out(false,['error'=>'locked, try later'],429);
  if(!hash_equals((string)$k['pass'],val('password'))){
    $f=(int)$k['fails']+1; q("UPDATE keys SET fails=?,locked=? WHERE id=?",[$f%5,$f>=5?time()+900:0,$k['id']]); out(false,['error'=>'wrong login'],401);
  }
  if(!in_array(status($k),['active','unused'],true)) out(false,['error'=>status($k)],403);
  $has=(bool)q("SELECT 1 FROM devices WHERE key_id=? AND device=?",[$k['id'],$d])->fetchColumn();
  if(!$has){
    if($a==='check') out(false,['error'=>'logged out'],403);
    $db->exec('BEGIN IMMEDIATE'); $open=true;
    try {
      $used=(int)q("SELECT COUNT(*) FROM devices WHERE key_id=?",[$k['id']])->fetchColumn();
      $max=(int)$k['max_dev'];
      if($max>0&&$used>=$max){$db->exec('ROLLBACK');out(false,['error'=>'max device reached'],403);}
      q("INSERT OR IGNORE INTO devices(key_id,device,at) VALUES(?,?,?)",[$k['id'],$d,time()]);
      // Only the first successful login sets expires. Generated keys remain unused indefinitely.
      q("UPDATE keys SET expires=?+days*86400 WHERE id=? AND expires=0",[time(),$k['id']]);
      $db->exec('COMMIT'); $open=false;
    } catch(Throwable $e) { if($open)$db->exec('ROLLBACK'); out(false,['error'=>'login could not be completed'],500); }
  }
  $k=q("SELECT * FROM keys WHERE id=?",[$k['id']])->fetch();
  q("UPDATE keys SET fails=0 WHERE id=?",[$k['id']]);
  out(true,['product'=>$pr['name'],'device_id'=>$d,'activated_at'=>date('c',$k['expires']-(int)$k['days']*86400),'expires'=>date('c',$k['expires'])]);
}

// Reseller API authentication.
$token=val('token');
$u=q("SELECT * FROM users WHERE token=? AND active=1 AND state='ok'",[$token])->fetch();
if(!$u||$token==='') out(false,['error'=>'bad token'],401);
if($a==='connect') out(true,['message'=>'Connected','user'=>$u['username'],'credits'=>($u['role']==='admin'||$u['unlimited'])?'unlimited':(int)$u['credits'],'products'=>catalog()]);
if($a==='create'){
  $count=val('count','1'); $devices=val('devices','1');
  if(!ctype_digit($count)||!ctype_digit($devices)) out(false,['error'=>'count and devices must be whole numbers'],422);
  $r=make_keys($u,val('plan_id'),$count,'API',val('username'),val('password'),$devices);
  if(isset($r['error'])) out(false,$r,422);
  $fresh=q("SELECT credits,unlimited FROM users WHERE id=?",[$u['id']])->fetch();
  out(true,$r+['remaining_credits'=>($u['role']==='admin'||$fresh['unlimited'])?'unlimited':(int)$fresh['credits']]);
}
if($a==='reset'){
  $username=val('username');
  if($username==='') out(false,['error'=>'username is required'],422);
  $k=q("SELECT id,code FROM keys WHERE code=? AND (owner=? OR ?='admin')",[$username,$u['id'],$u['role']])->fetch();
  if(!$k) out(false,['error'=>'key not found'],404);
  $db->beginTransaction();
  try{$n=q("DELETE FROM devices WHERE key_id=?",[$k['id']])->rowCount();$db->commit();}
  catch(Throwable $e){if($db->inTransaction())$db->rollBack();out(false,['error'=>'reset failed'],500);}
  out(true,['message'=>'Device reset successful','username'=>$k['code'],'removed_devices'=>$n,'device_id'=>null]);
}
if($a==='stop'){
  $username=val('username');
  if($username==='') out(false,['error'=>'username is required'],422);
  $k=q("SELECT id,code,state FROM keys WHERE code=? AND (owner=? OR ?='admin')",[$username,$u['id'],$u['role']])->fetch();
  if(!$k) out(false,['error'=>'key not found'],404);
  if(!in_array($k['state'],['ok','stopped'],true)) out(false,['error'=>'banned or restricted keys cannot be toggled'],403);
  $next=$k['state']==='stopped'?'ok':'stopped';
  q("UPDATE keys SET state=? WHERE id=?",[$next,$k['id']]);
  out(true,['message'=>$next==='stopped'?'Key stopped':'Key started','username'=>$k['code'],'status'=>$next]);
}
out(false,['error'=>'unknown action'],404);
