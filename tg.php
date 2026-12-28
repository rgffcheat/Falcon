<?php
// Telegram approval + backup. Only this chat ID receives and approves.
const OWNER_CHAT='6739795427';
function setting($k,$d=''){$v=q("SELECT v FROM settings WHERE k=?",[$k])->fetchColumn();return $v===false?$d:$v;}
function save_setting($k,$v){q("INSERT OR REPLACE INTO settings(k,v) VALUES(?,?)",[$k,(string)$v]);}
function tg($method,$data=[],$token=null,$timeout=10){
  $c=curl_init('https://api.telegram.org/bot'.($token??setting('tg_token')).'/'.$method);
  curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$data,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>$timeout]);
  $r=json_decode((string)curl_exec($c),true); curl_close($c);
  return is_array($r)?$r:['ok'=>false];
}
function device_hash(){
  $d=$_COOKIE['adm_dev']??'';
  if(!is_string($d)||!preg_match('/^[a-f0-9]{64}$/',$d)){
    $d=bin2hex(random_bytes(32)); $_COOKIE['adm_dev']=$d;
  }
  if(!headers_sent()) setcookie('adm_dev',$d,['expires'=>time()+31536000,'path'=>'/','httponly'=>true,'samesite'=>'Strict','secure'=>!empty($_SERVER['HTTPS'])]);
  return hash('sha256',$d);
}
function device_row($uid){return q("SELECT * FROM admin_devices WHERE uid=? AND hash=?",[$uid,device_hash()])->fetch();}
function approved($uid){$r=device_row($uid);return $r&&$r['status']==='approved';}
function current_user(){
  $u=q("SELECT * FROM users WHERE id=? AND active=1 AND state='ok'",[$_SESSION['uid']??0])->fetch();
  if($u&&$u['role']==='admin'&&!approved($u['id'])){unset($_SESSION['uid']);return false;}
  return $u;
}
// sends Yes/No to the owner; does not resend while a request is still fresh
function ask_approval($uid,$token=null){
  $r=device_row($uid);
  if($r&&$r['status']==='pending'&&time()-$r['at']<300) return true;
  $req=bin2hex(random_bytes(12));
  $ua=substr((string)($_SERVER['HTTP_USER_AGENT']??'unknown'),0,200); $ip=$_SERVER['REMOTE_ADDR']??'';
  q("INSERT OR REPLACE INTO admin_devices(uid,hash,status,req,ua,ip,at) VALUES(?,?,'pending',?,?,?,?)",[$uid,device_hash(),$req,$ua,$ip,time()]);
  $res=tg('sendMessage',['chat_id'=>OWNER_CHAT,'text'=>"New admin login request\nDevice: $ua\nIP: $ip\nTime: ".date('d M Y, h:i A')."\nAllow only if this is you.",
    'reply_markup'=>json_encode(['inline_keyboard'=>[[['text'=>'✅ Approve','callback_data'=>"ok:$req"],['text'=>'❌ Deny','callback_data'=>"no:$req"]]]])],$token);
  if(empty($res['ok'])) q("DELETE FROM admin_devices WHERE req=?",[$req]);
  return !empty($res['ok']);
}
function send_backup(){
  global $db;
  $tmp=__DIR__.'/data/auto-'.bin2hex(random_bytes(6)).'.sqlite';
  $db->exec("VACUUM INTO ".$db->quote($tmp));
  $r=tg('sendDocument',['chat_id'=>OWNER_CHAT,'caption'=>'Backup '.date('d M Y, h:i A'),'document'=>new CURLFile($tmp,'application/octet-stream','falcon-backup-'.date('Y-m-d-His').'.sqlite')],null,120);
  unlink($tmp);
  if(!empty($r['ok'])) save_setting('bk_last',time());
  return !empty($r['ok']);
}
