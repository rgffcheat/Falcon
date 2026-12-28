<?php
require 'config.php';
header('Content-Type: application/json');
function out($ok,$x=[]){echo json_encode(['ok'=>$ok]+$x);exit;}
function in($n){return is_string($_POST[$n]??null)?trim($_POST[$n]):'';}
$a=in('action');
if($a==='login'){ // used by your app or file
  $pr=q("SELECT * FROM products WHERE secret=? AND active=1",[in('app_secret')])->fetch(); if(!$pr) out(false,['error'=>'unknown app']);
  $k=q("SELECT * FROM keys WHERE code=? AND product=?",[in('username'),$pr['id']])->fetch(); $d=in('device');
  if(!$k||$d==='') out(false,['error'=>'wrong login']);
  if($k['locked']>time()) out(false,['error'=>'locked, try later']);
  if(!hash_equals((string)$k['pass'],in('password'))){
    $f=$k['fails']+1; q("UPDATE keys SET fails=?,locked=? WHERE id=?",[$f%5,$f>=5?time()+900:0,$k['id']]); out(false,['error'=>'wrong login']);
  }
  if(!in_array(status($k),['active','unused'])) out(false,['error'=>status($k)]);
  // time starts at the first login
  q("UPDATE keys SET expires=?+days*86400 WHERE id=? AND expires=0",[time(),$k['id']]);
  q("UPDATE keys SET device=? WHERE id=? AND device IS NULL",[$d,$k['id']]);
  $k=q("SELECT * FROM keys WHERE id=?",[$k['id']])->fetch();
  if($k['device']!==$d) out(false,['error'=>'other device']);
  q("UPDATE keys SET fails=0 WHERE id=?",[$k['id']]);
  out(true,['product'=>$pr['name'],'expires'=>date('c',$k['expires'])]);
}
// reseller bot or website
$u=q("SELECT * FROM users WHERE token=? AND active=1 AND state='ok'",[in('token')])->fetch(); if(!$u||in('token')==='') out(false,['error'=>'bad token']);
if($a==='connect') out(true,['message'=>'Connected','user'=>$u['username'],'credits'=>($u['role']==='admin'||$u['unlimited'])?'unlimited':(int)$u['credits'],'products'=>catalog()]);
if($a==='create'){$r=make_keys($u,in('plan_id'),in('count')?:1,'API',in('username'),in('password')); isset($r['error'])?out(false,$r):out(true,$r);}
if($a==='reset'){
  $n=q("UPDATE keys SET device=NULL WHERE code=? AND (owner=? OR ?=1)",[in('username'),$u['id'],(int)($u['role']==='admin')])->rowCount();
  out($n>0,$n?['message'=>'Device reset']:['error'=>'key not found']);
}
out(false,['error'=>'unknown action']);
