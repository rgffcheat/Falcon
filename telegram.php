<?php
require 'config.php';
$expected=setting('telegram_webhook_secret','');$provided=$_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN']??'';
if(!$expected||!hash_equals($expected,$provided)){http_response_code(403);exit('Forbidden');}
$u=json_decode(file_get_contents('php://input'),true)?:[];$cb=$u['callback_query']??null;
if(!$cb){http_response_code(200);exit('OK');}
$chat=(string)($cb['message']['chat']['id']??'');
if($chat!==setting('security_chat_id','6739795427')){http_response_code(403);exit('Wrong chat');}
$data=(string)($cb['data']??'');
if(!preg_match('/^(ap|no):(\d+):([a-f0-9]{24})$/',$data,$m)){http_response_code(200);exit('OK');}
$decision=$m[1]==='ap'?'approved':'rejected';$id=(int)$m[2];$nonce=$m[3];
$r=q("SELECT * FROM admin_login_requests WHERE id=? AND request_hash=? AND status='pending'",[$id,hash('sha256',$nonce)])->fetch();
if($r&&(int)$r['expires']>=time())q("UPDATE admin_login_requests SET status=? WHERE id=? AND status='pending'",[$decision,$id]);
$answer=$r?($decision==='approved'?'Login approved. The waiting browser can continue.':'Login rejected. Access denied.'):'This request is invalid, already handled or expired.';
tg_call('answerCallbackQuery',['callback_query_id'=>$cb['id'],'text'=>$answer,'show_alert'=>true]);
if($r&& !empty($r['telegram_message']))tg_call('editMessageReplyMarkup',['chat_id'=>$chat,'message_id'=>(int)$r['telegram_message'],'reply_markup'=>json_encode(['inline_keyboard'=>[]])]);
http_response_code(200);echo 'OK';
