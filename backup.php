<?php
require 'config.php';
$me=current_user();
if(!$me) go('login.php');
if($me['role']!=='admin'){http_response_code(403);exit('Admin only.');}
$msg='';
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  if(!password_verify((string)($_POST['password']??''),$me['password'])) $msg='Wrong admin password.';
  elseif(($_POST['a']??'')==='down'){
    $tmp=__DIR__.'/data/export-'.bin2hex(random_bytes(6)).'.sqlite';
    $db->exec("VACUUM INTO ".$db->quote($tmp));
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="falcon-backup-'.date('Y-m-d-His').'.sqlite"');
    header('Content-Length: '.filesize($tmp));
    readfile($tmp); unlink($tmp); exit;
  } else {
    $f=$_FILES['db']??null; $new=__DIR__.'/data/restore.tmp';
    if(!$f||$f['error']!==UPLOAD_ERR_OK||!move_uploaded_file($f['tmp_name'],$new)) $msg='Upload failed. Choose a backup file.';
    else{
      try{
        if(file_get_contents($new,false,null,0,15)!=='SQLite format 3') throw new Exception('not sqlite');
        $t=new PDO('sqlite:'.$new); $t->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        if($t->query("PRAGMA integrity_check")->fetchColumn()!=='ok') throw new Exception('damaged');
        $t->query("SELECT code FROM keys LIMIT 1");
        if(!$t->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn()) throw new Exception('no admin');
        // keep the current bot link and approved devices after a restore
        $t->exec("CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY,v TEXT)");
        $t->exec("CREATE TABLE IF NOT EXISTS admin_devices(id INTEGER PRIMARY KEY,uid INTEGER,hash TEXT,status TEXT,req TEXT,ua TEXT,ip TEXT,at INTEGER,UNIQUE(uid,hash))");
        $t->exec("ATTACH ".$t->quote(DB_FILE)." AS cur");
        $t->exec("DELETE FROM main.settings WHERE k LIKE 'tg\_%' ESCAPE '\'");
        $t->exec("INSERT INTO main.settings SELECT * FROM cur.settings WHERE k LIKE 'tg\_%' ESCAPE '\'");
        $t->exec("DELETE FROM main.admin_devices");$t->exec("INSERT INTO main.admin_devices SELECT * FROM cur.admin_devices");
        // admin ids can differ in an older backup
        $t->exec("UPDATE main.admin_devices SET uid=(SELECT id FROM main.users WHERE role='admin' LIMIT 1)");
        $t->exec("DETACH cur");
        $t=null;
        // keep a copy of the current data before replacing it
        $old=__DIR__.'/data/before-restore.sqlite'; if(file_exists($old)) unlink($old);
        $db->exec("VACUUM INTO ".$db->quote($old));
        $db=null;
        if(!rename($new,DB_FILE)) throw new Exception('move failed');
        $_SESSION=[]; session_destroy(); go('index.php');
      }catch(Exception $x){ $t=null; if(file_exists($new)) unlink($new); $msg='That file is not a valid Falcon backup.'; }
    }
  }
}
page_head('Database backup'); ?>
<header><a class="go" href="app.php">Back</a><h2 style="margin:0">Database</h2></header><main>
<?php if($msg):?><div class="msg"><?= e($msg) ?></div><?php endif ?>
<form class="card" method="post"><h2>Download database</h2><?= csrf() ?><input type="password" name="password" placeholder="Admin password" required><button name="a" value="down">Download backup</button></form>
<form class="card" method="post" enctype="multipart/form-data"><h2>Upload database</h2><p>This replaces all current data.</p><?= csrf() ?><input type="file" name="db" accept=".sqlite" required><input type="password" name="password" placeholder="Admin password" required><button name="a" value="up">Restore backup</button></form>
</main>
