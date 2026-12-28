<?php
// Runs one cycle, then exits. The Dockerfile restarts it in a loop.
if(PHP_SAPI!=='cli') exit;
require __DIR__.'/config.php';
if(getenv('RESET_BOT')==='1' && !file_exists('/tmp/bot-reset')){ q("DELETE FROM settings WHERE k='tg_token'"); q("DELETE FROM admin_devices"); touch('/tmp/bot-reset'); }
save_setting('beat',time());
fp_scan();
if(setting('tg_token')===''){sleep(3);exit;}
$every=(int)setting('bk_every','0');
if(setting('bk_on')==='1' && $every>0 && time()-(int)setting('bk_last','0')>=$every && time()-(int)setting('bk_try','0')>=300){
  save_setting('bk_try',time()); send_backup();
}
$r=tg('getUpdates',['offset'=>(int)setting('tg_offset','0'),'timeout'=>20,'allowed_updates'=>json_encode(['callback_query'])],null,30);
if(empty($r['ok'])){sleep(5);exit;}
foreach($r['result'] as $up){
  save_setting('tg_offset',$up['update_id']+1);
  $cb=$up['callback_query']??null;
  if(!$cb || (string)$cb['from']['id']!==OWNER_CHAT) continue;
  [$what,$req]=array_pad(explode(':',(string)($cb['data']??''),2),2,'');
  $new=$what==='ok'?'approved':'denied';
  $done=q("UPDATE admin_devices SET status=? WHERE req=? AND status='pending' AND at>?",[$new,$req,time()-300])->rowCount();
  $text=$done?"Login $new.":'This request has expired.';
  tg('answerCallbackQuery',['callback_query_id'=>$cb['id'],'text'=>$text]);
  if(isset($cb['message'])) tg('editMessageText',['chat_id'=>OWNER_CHAT,'message_id'=>$cb['message']['message_id'],'text'=>$text]);
}
