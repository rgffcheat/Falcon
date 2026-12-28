<?php
require 'config.php';
$uid=$_SESSION['pre']??0;
$u=q("SELECT * FROM users WHERE id=? AND role='admin' AND active=1 AND state='ok'",[$uid])->fetch();
if(!$u || time()-($_SESSION['pre_t']??0)>600) go('login.php');
$r=device_row($u['id']);
$state=$r?($r['status']==='pending'&&time()-$r['at']>=300?'expired':$r['status']):'none';
if($state==='approved' && setting('tg_token')!==''){
  if(isset($_GET['check'])) exit('approved');
  session_regenerate_id(true); unset($_SESSION['pre'],$_SESSION['pre_t']); $_SESSION['uid']=$u['id']; go('app.php');
}
if(isset($_GET['check'])) exit($state);
$err='';
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  if(setting('tg_token')===''){
    $t=trim((string)($_POST['token']??''));
    if(!preg_match('/^\d+:[A-Za-z0-9_-]{30,}$/',$t) || empty(tg('getMe',[],$t)['ok'])) $err='That bot token is not valid.';
    elseif(!empty(tg('getWebhookInfo',[],$t)['result']['url'])) $err='This bot already uses a webhook. Create a new bot.';
    else{
      q("DELETE FROM admin_devices WHERE uid=?",[$u['id']]);
      if(ask_approval($u['id'],$t)){save_setting('tg_token',$t);save_setting('tg_offset',0);go('verify.php');}
      $err='Message not sent. Open the bot in Telegram, press Start, then try again.';
    }
  }else{
    q("DELETE FROM admin_devices WHERE uid=? AND hash=?",[$u['id'],device_hash()]);
    if(ask_approval($u['id'])) go('verify.php');
    $err='Could not reach the bot.';
  }
}
$setup=setting('tg_token')==='';
page_head('Device approval','center'); ?>
<form class="card box" method="post"><?= csrf() ?><h1><?= $setup?'Link your bot':'Device approval' ?></h1>
<?php if($err):?><div class="msg"><?= e($err) ?></div><?php endif ?>
<?php if($setup):?><p>First open your bot in Telegram and press Start.</p><input name="token" type="password" placeholder="Bot token" autocomplete="off" required><button>Link bot</button>
<?php else:?><p id="s"><?= $state==='pending'?'Approve this login in your Telegram bot.':($state==='denied'?'Login denied.':'Request expired.') ?></p>
<?php if(time()-(int)setting('beat','0')>90):?><div class="msg">The background worker is not running, so approval cannot arrive.</div><?php endif ?>
<?php if($state!=='pending'):?><button>Send request again</button><?php else:?>
<script>setInterval(async()=>{const t=await (await fetch('verify.php?check=1')).text();if(t!=='pending')location.href='verify.php'},3000)</script><?php endif; endif ?></form>
