<?php
require 'config.php';header('Content-Type: application/json');
$x=$_SESSION['admin_pending']??null;if(!$x){http_response_code(401);echo json_encode(['status'=>'none']);exit;}
$r=q("SELECT * FROM admin_login_requests WHERE id=? AND user_id=? AND request_hash=?",[(int)$x['id'],(int)$x['uid'],hash('sha256',(string)$x['nonce'])])->fetch();
if(!$r){echo json_encode(['status'=>'failed']);exit;}
if($r['status']==='approved'){
  if((int)$r['expires']<time()){echo json_encode(['status'=>'expired']);exit;}
  q("INSERT OR IGNORE INTO admin_devices(device_hash,user_id,approved_at) VALUES(?,?,?)",[$r['device_hash'],$r['user_id'],time()]);
  session_regenerate_id(true);$_SESSION['uid']=(int)$r['user_id'];$_SESSION['admin_device']=$r['device_hash'];unset($_SESSION['admin_pending']);
}
echo json_encode(['status'=>$r['status']]);
