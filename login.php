<?php
require 'config.php';
if(empty($_SESSION['human'])) go('index.php');
$err='';
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $n=trim((string)($_POST['username']??'')); $p=(string)($_POST['password']??'');
  $u=q("SELECT * FROM users WHERE username=? AND role='admin'",[$n])->fetch();
  if($u&&$u['locked']>time()) $err='Too many attempts. Try again in 5 minutes.';
  elseif($u&&$u['active']&&$u['state']==='ok'&&password_verify($p,$u['password'])){
    q("UPDATE users SET fails=0 WHERE id=?",[$u['id']]);
    $device=$_COOKIE['falcon_admin_device']??'';
    if(!preg_match('/^[a-f0-9]{64}$/',$device)){
      $device=bin2hex(random_bytes(32));
      setcookie('falcon_admin_device',$device,['expires'=>time()+31536000*2,'path'=>'/','secure'=>!empty($_SERVER['HTTPS']),'httponly'=>true,'samesite'=>'Strict']);
    }
    $dh=hash('sha256',$device);
    if(q("SELECT 1 FROM admin_devices WHERE device_hash=?",[$dh])->fetchColumn()){
      session_regenerate_id(true);$_SESSION['uid']=$u['id'];$_SESSION['admin_device']=$dh;go('app.php');
    }
    $rawToken=trim((string)($_POST['bot_token']??''));
    if(!bot_token()){
      if($rawToken==='')$err='First-time setup: enter your Telegram Bot Token.';
      else{
        // Validate token before storing it.
        $test=json_decode(@file_get_contents('https://api.telegram.org/bot'.$rawToken.'/getMe'),true);
        if(!is_array($test)||empty($test['ok']))$err='Invalid Telegram Bot Token. Check it and try again.';
        else{put_setting('telegram_token_enc',telegram_token_encrypt($rawToken));put_setting('telegram_webhook_set','');ensure_tg_webhook();}
      }
    }elseif($rawToken!==''){
      $test=json_decode(@file_get_contents('https://api.telegram.org/bot'.$rawToken.'/getMe'),true);
      if(!is_array($test)||empty($test['ok']))$err='Invalid Telegram Bot Token.';
      else{put_setting('telegram_token_enc',telegram_token_encrypt($rawToken));put_setting('telegram_webhook_set','');ensure_tg_webhook();}
    }
    if(!$err){
      if(!bot_token())$err='Telegram bot is not configured.';
      else{
        ensure_tg_webhook();
        $nonce=bin2hex(random_bytes(12));$now=time();
        $ins=q("INSERT INTO admin_login_requests(user_id,device_hash,request_hash,status,created,expires) VALUES(?,?,?,'pending',?,?)",[$u['id'],$dh,hash('sha256',$nonce),$now,$now+600]);
        $rid=(int)$db->lastInsertId();
        $kb=['inline_keyboard'=>[[['text'=>'✅ APPROVE LOGIN','callback_data'=>'ap:'.$rid.':'.$nonce]],[['text'=>'❌ REJECT LOGIN','callback_data'=>'no:'.$rid.':'.$nonce]]]];
        $msg="🔐 Falcon Cheats · Admin device approval\n\nAdmin: ".$u['username']."\nDevice: ".substr($dh,0,16)."…\nTime: ".date('d M Y, h:i:s A')."\n\nApprove only if this login was requested by you. This request expires in 10 minutes.";
        $sent=tg_call('sendMessage',['chat_id'=>setting('security_chat_id','6739795427'),'text'=>$msg,'reply_markup'=>json_encode($kb)]);
        if(empty($sent['ok'])){q("UPDATE admin_login_requests SET status='failed' WHERE id=?",[$rid]);$err='Telegram notification failed: '.($sent['description']??'check bot permissions and chat ID');}
        else{
          q("UPDATE admin_login_requests SET telegram_message=? WHERE id=?",[(int)($sent['result']['message_id']??0),$rid]);
          $_SESSION['admin_pending']=['id'=>$rid,'nonce'=>$nonce,'uid'=>(int)$u['id']];
          session_regenerate_id(true);$_SESSION['admin_pending']=['id'=>$rid,'nonce'=>$nonce,'uid'=>(int)$u['id']];
          go('login.php?pending=1');
        }
      }
    }
  }else{
    if($u){$f=$u['fails']+1;q("UPDATE users SET fails=?,locked=? WHERE id=?",[$f%5,$f>=5?time()+300:0,$u['id']]);}
    $err='Wrong username or password.';
  }
}
$pending=$_GET['pending']??'';
page_head('Admin secure login','center'); ?>
<form class="card box" method="post"><div class="brand">Falcon Cheats</div><p>Secure administrator access</p>
<h1 style="margin-top:22px"><?= $pending?'Device approval pending':'Admin login' ?></h1>
<?php if($pending): ?>
<p>Your login request was sent to the configured Telegram security chat. Approve it in Telegram to continue.</p><div class="msg" id="approvalState">Waiting for Telegram approval…</div><button type="button" onclick="location.reload()">Check again</button>
<?php else: ?>
<?= csrf() ?><input name="username" placeholder="Admin username" autocomplete="username" required><input name="password" type="password" placeholder="Admin password" autocomplete="current-password" required>
<?php if(!bot_token()): ?><p>First-time security setup: enter your Telegram bot token. Approval requests will be sent to Chat ID <?= e(setting('security_chat_id','6739795427')) ?>.</p><input name="bot_token" type="password" placeholder="Telegram Bot Token" autocomplete="off" required><?php else: ?><details><summary>Replace Telegram bot token (optional)</summary><input name="bot_token" type="password" placeholder="New Telegram Bot Token" autocomplete="off"></details><?php endif ?>
<?php if($err):?><div class="msg"><?= e($err) ?></div><?php endif ?>
<button>Continue securely</button>
<?php endif ?></form>
<?php if($pending): ?><script>
(async()=>{const box=document.getElementById('approvalState');for(let i=0;i<120;i++){try{const r=await fetch('auth_status.php',{cache:'no-store'});const d=await r.json();if(d.status==='approved'){location.href='app.php';return;}if(d.status==='rejected'||d.status==='expired'||d.status==='failed'){box.textContent='Login '+d.status+'. Return and try again.';return;}}catch(e){}await new Promise(r=>setTimeout(r,2500));}box.textContent='Approval timed out. Please log in again.';})();
</script><?php endif ?>
