<?php
require 'config.php';
if(empty($_SESSION['human'])) go('index.php');
$setup=!q("SELECT COUNT(*) FROM users")->fetchColumn(); $err='';
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $n=trim((string)($_POST['username']??'')); $p=(string)($_POST['password']??'');
  if($setup){
    if(strlen($n)<3||strlen($p)<8) $err='Username needs 3+ characters, password 8+.';
    else{q("INSERT INTO users(username,password,role,token) VALUES(?,?,'admin',?)",[$n,password_hash($p,PASSWORD_DEFAULT),bin2hex(random_bytes(24))]);go('login.php');}
  }else{
    $u=q("SELECT * FROM users WHERE username=?",[$n])->fetch();
    if($u&&$u['locked']>time()) $err='Too many attempts. Try again in 5 minutes.';
    elseif($u&&$u['active']&&$u['state']==='ok'&&password_verify($p,$u['password'])){q("UPDATE users SET fails=0 WHERE id=?",[$u['id']]);session_regenerate_id(true);
      if($u['role']==='admin' && (setting('tg_token')==='' || !approved($u['id']))){
        unset($_SESSION['uid']);$_SESSION['pre']=$u['id'];$_SESSION['pre_t']=time();
        if(setting('tg_token')!=='') ask_approval($u['id']);
        go('verify.php');
      }
      $_SESSION['uid']=$u['id'];go('app.php');}
    else{if($u){$f=$u['fails']+1;q("UPDATE users SET fails=?,locked=? WHERE id=?",[$f%5,$f>=5?time()+300:0,$u['id']]);}$err='Wrong username or password.';}
  }
}
page_head('Login','center'); ?>
<form class="card box" method="post"><div class="brand">Falcon Cheats</div><p>Your keys, devices and customers in one place</p>
<h1 style="margin-top:22px"><?= $setup?'Create admin account':'Log in' ?></h1><?= csrf() ?>
<input name="username" placeholder="Username" autocomplete="username" required><input name="password" type="password" placeholder="Password" required>
<?php if($err):?><div class="msg"><?= e($err) ?></div><?php endif ?>
<button><?= $setup?'Create account':'Log in' ?></button></form>
