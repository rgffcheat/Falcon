<?php
require 'config.php';
$me=q("SELECT * FROM users WHERE id=? AND active=1 AND state='ok'",[$_SESSION['uid']??0])->fetch();
if(!$me)go('login.php');if($me['role']!=='admin'){http_response_code(403);exit('Admin only.');}
if(empty($_SESSION['admin_device'])||!q("SELECT 1 FROM admin_devices WHERE device_hash=? AND user_id=?",[$_SESSION['admin_device'],$me['id']])->fetchColumn())go('login.php');
$msg='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 check_csrf();$a=$_POST['a']??'';
 if($a==='auto'){
  $enabled=isset($_POST['enabled'])?'1':'0';$interval=(int)($_POST['interval']??3600);
  $allowed=[3600,7200,21600,43200,86400,172800,604800,2592000];if(!in_array($interval,$allowed,true))$interval=3600;
  put_setting('backup_enabled',$enabled);put_setting('backup_interval',(string)$interval);
  if(isset($_POST['reset_last']))put_setting('backup_last','0');
  $msg='Automatic backup settings saved.';
 }elseif($a==='test'){
  if(!bot_token())$msg='Telegram Bot Token is not configured.';
  else{$r=tg_call('sendMessage',['chat_id'=>setting('security_chat_id','6739795427'),'text'=>'✅ Falcon Cheats backup/security bot connection test successful.']);$msg=!empty($r['ok'])?'Telegram test message sent.':('Telegram error: '.($r['description']??'unknown'));}
 }elseif(!password_verify((string)($_POST['password']??''),$me['password']))$msg='Wrong admin password.';
 elseif($a==='down'){
  $tmp=__DIR__.'/data/export-'.bin2hex(random_bytes(6)).'.sqlite';$db->exec('VACUUM INTO '.$db->quote($tmp));header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="falcon-backup-'.date('Y-m-d-His').'.sqlite"');header('Content-Length: '.filesize($tmp));readfile($tmp);unlink($tmp);exit;
 }elseif($a==='up'){
  $f=$_FILES['db']??null;$new=__DIR__.'/data/restore.tmp';
  if(!$f||$f['error']!==UPLOAD_ERR_OK||!move_uploaded_file($f['tmp_name'],$new))$msg='Upload failed. Choose a backup file.';
  else{try{if(file_get_contents($new,false,null,0,15)!=='SQLite format 3')throw new Exception('not sqlite');$t=new PDO('sqlite:'.$new);$t->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);if($t->query('PRAGMA integrity_check')->fetchColumn()!=='ok')throw new Exception('damaged');$t->query('SELECT code FROM keys LIMIT 1');if(!$t->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn())throw new Exception('no admin');$t=null;$old=__DIR__.'/data/before-restore.sqlite';if(file_exists($old))unlink($old);$db->exec('VACUUM INTO '.$db->quote($old));$db=null;if(!rename($new,DB_FILE))throw new Exception('move failed');$_SESSION=[];session_destroy();go('index.php');}catch(Exception $x){$t=null;if(file_exists($new))unlink($new);$msg='That file is not a valid Falcon backup.';}}
 }
}
$enabled=setting('backup_enabled','0')==='1';$interval=(int)setting('backup_interval','3600');$last=(int)setting('backup_last','0');$cron=setting('cron_secret','');$base=(isset($_SERVER['HTTP_HOST'])?'https://'.$_SERVER['HTTP_HOST']:'');
page_head('Database backup'); ?>
<header><a class="go" href="app.php">Back</a><h2 style="margin:0">Backup & Security</h2></header><main>
<?php if($msg):?><div class="msg"><?=e($msg)?></div><?php endif ?>
<section class="card"><h2>Automatic Telegram Backup</h2><p>Database backup will be sent to the configured Telegram security chat <b><?=e(setting('security_chat_id','6739795427'))?></b>.</p>
<form method="post"><?=csrf()?>
<label style="display:flex;align-items:center;gap:10px"><input type="checkbox" name="enabled" value="1" <?=$enabled?'checked':''?>> Enable automatic backup</label>
<label>Backup interval</label><select name="interval"><?php foreach([3600=>'Every 1 hour',7200=>'Every 2 hours',21600=>'Every 6 hours',43200=>'Every 12 hours',86400=>'Every 24 hours',172800=>'Every 2 days',604800=>'Every 7 days',2592000=>'Every 30 days'] as $v=>$label):?><option value="<?=$v?>" <?=$interval===$v?'selected':''?>><?=e($label)?></option><?php endforeach ?></select>
<button name="a" value="auto">Save automatic backup settings</button></form>
<p>Last backup attempt: <b><?= $last?e(date('d M Y, h:i:s A',$last)):'Not yet run' ?></b></p>
<form method="post"><?=csrf()?><button class="secondary" name="a" value="test">Send Telegram test message</button></form>
</section>
<section class="card"><h2>Scheduler setup (Railway)</h2><p>For reliable backups even when the website is idle, configure a Railway Cron service to call this URL every minute. The selected interval controls when a backup is actually sent.</p><code style="overflow-wrap:anywhere;display:block"><?=e($base.'/cron.php?key='.$cron)?></code><p class="muted">Keep this URL private. Anyone with it can trigger the backup scheduler. Normal website traffic also checks whether a backup is due, but scheduled cron is recommended because sleeping services receive no requests.</p></section>
<form class="card" method="post"><h2>Download database</h2><?=csrf()?><input type="password" name="password" placeholder="Admin password" required><button name="a" value="down">Download backup</button></form>
<form class="card" method="post" enctype="multipart/form-data"><h2>Restore database</h2><p>This replaces all current data. Keep a backup first.</p><?=csrf()?><input type="file" name="db" accept=".sqlite" required><input type="password" name="password" placeholder="Admin password" required><button name="a" value="up">Restore database</button></form>
</main>
