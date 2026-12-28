<?php
require 'config.php';
$me=current_user(); if(!$me) go('login.php');
if($me['role']!=='admin'){http_response_code(403);exit('Admin only.');}
$msg='';
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf(); $a=$_POST['a']??'';
  if($a==='save'){
    $n=max(1,min(365,(int)($_POST['n']??1))); $unit=($_POST['unit']??'')==='d'?86400:3600;
    save_setting('bk_every',$n*$unit); save_setting('bk_on',isset($_POST['on'])?1:0); save_setting('bk_last',time()); save_setting('bk_try',0); $msg='Saved.';
  }elseif($a==='now') $msg=send_backup()?'Backup sent to the bot.':'Backup failed.';
  elseif($a==='remove'){q("DELETE FROM admin_devices WHERE id=? AND hash<>?",[(int)$_POST['id'],device_hash()]);$msg='Device removed.';}
  elseif($a==='unlink'){
    if(!password_verify((string)($_POST['password']??''),$me['password'])) $msg='Wrong admin password.';
    else{q("DELETE FROM settings WHERE k='tg_token'");q("DELETE FROM admin_devices");$_SESSION=[];session_destroy();go('login.php');}
  }
}
$every=(int)setting('bk_every','3600'); $days=$every%86400===0;
page_head('Bot & backup'); ?>
<header><a class="go" href="app.php">Back</a><h2 style="margin:0">Bot &amp; backup</h2></header><main>
<?php if($msg):?><div class="msg"><?= e($msg) ?></div><?php endif ?>
<form class="card" method="post"><h2>Auto backup</h2><?= csrf() ?><label><input type="checkbox" name="on" style="width:auto" <?= setting('bk_on')==='1'?'checked':'' ?>> Send backups to the bot</label>
<div class="two"><input type="number" name="n" min="1" max="365" value="<?= $days?$every/86400:$every/3600 ?>"><select name="unit"><option value="h">Hours</option><option value="d" <?= $days?'selected':'' ?>>Days</option></select></div>
<button name="a" value="save">Save</button><button name="a" value="now">Send backup now</button></form>
<section class="card"><h2>Admin devices</h2><?php foreach(q("SELECT * FROM admin_devices ORDER BY at DESC") as $d):?><form class="item" method="post"><?= csrf() ?><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><div><?= e($d['ua']) ?><small> <?= e($d['ip'].' · '.$d['status'].($d['hash']===device_hash()?' · this device':'')) ?></small></div><?php if($d['hash']!==device_hash()):?><button name="a" value="remove">Remove</button><?php endif ?></form><?php endforeach ?></section>
<form class="card" method="post"><h2>Change bot</h2><?= csrf() ?><input type="password" name="password" placeholder="Admin password" required><button name="a" value="unlink">Unlink bot and log out</button></form>
</main>
