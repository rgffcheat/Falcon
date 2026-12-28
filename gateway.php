<?php
require 'config.php';
$me=current_user(); if(!$me) go('login.php');
if($me['role']!=='admin'){http_response_code(403);exit('Admin only.');}
$msg='';
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf(); $v=fn($k)=>trim((string)($_POST[$k]??''));
  $pw=preg_replace('/\s/','',$v('pw'));
  if(($_POST['a']??'')==='test'){
    try{$mails=fp_fetch();$ok=count(array_filter(array_map('fp_parse',$mails)));$msg="Gmail connected. FamPay mails found: ".count($mails).", accepted: $ok.";}
    catch(Exception $x){$msg=$x->getMessage().'. Check Gmail and app password.';}
  }elseif(!password_verify((string)($_POST['password']??''),$me['password'])) $msg='Wrong admin password.';
  elseif(!preg_match('/^[\w.\-]{2,}@[A-Za-z0-9]{2,}$/D',$v('upi'))) $msg='Check the UPI ID.';
  elseif(!preg_match('/^[A-Za-z0-9._+-]+@[A-Za-z0-9.-]+$/D',$v('gmail'))) $msg='Check the Gmail address.';
  elseif($pw!=='' && !preg_match('/^[A-Za-z]{16}$/D',$pw)) $msg='The app password has 16 letters.';
  elseif((float)$v('price')<=0) $msg='Set a price per credit.';
  else{
    foreach(['fp_upi'=>$v('upi'),'fp_gmail'=>$v('gmail'),'fp_shop'=>$v('shop'),'fp_domain'=>strtolower($v('domain'))?:'famapp.in','price'=>(int)round((float)$v('price')*100),'min_credits'=>max(1,(int)$v('min')),'fp_on'=>isset($_POST['on'])?1:0] as $k=>$val) save_setting($k,$val);
    if($pw!=='') save_setting('fp_pw',$pw);
    $msg='Saved.';
  }
}
$in=fn($n,$val,$label,$type='text')=>'<label>'.$label.'</label><input name="'.$n.'" type="'.$type.'" value="'.e($val).'" autocomplete="off">';
page_head('Payment gateway'); ?>
<header><a class="go" href="app.php">Back</a><h2 style="margin:0">Payment gateway</h2></header><main>
<?php if($msg):?><div class="msg"><?= e($msg) ?></div><?php endif ?>
<?php foreach(['fp_err'=>'Last Gmail error: ','fp_rejected'=>'A mail was rejected from domain: '] as $k=>$l) if(setting($k)!=='') echo '<div class="msg">'.e($l.setting($k)).'</div>'; ?>
<form class="card" method="post"><h2>FamPay</h2><?= csrf() ?>
<label><input type="checkbox" name="on" style="width:auto" <?= setting('fp_on')==='1'?'checked':'' ?>> Payments on</label>
<?= $in('price',(int)setting('price')/100 ?: '','Price of 1 credit (₹)').$in('min',setting('min_credits','1'),'Minimum credits').$in('upi',setting('fp_upi'),'FamPay UPI ID').$in('gmail',setting('fp_gmail'),'Gmail').$in('pw','','Gmail app password'.(setting('fp_pw')!==''?' (saved, leave empty to keep)':''),'password').$in('shop',setting('fp_shop','Falcon Cheats'),'Shop name').$in('domain',setting('fp_domain','famapp.in'),'FamPay mail sender domain') ?>
<input type="password" name="password" placeholder="Admin password (to save)"><button name="a" value="save">Save</button><button name="a" value="test">Test Gmail</button></form>
<section class="card"><h2>Payments</h2><?php foreach(q("SELECT t.*,u.username FROM topups t LEFT JOIN users u ON u.id=t.uid WHERE status='paid' ORDER BY t.id DESC LIMIT 30") as $r):?><div class="item"><div><?= e($r['username']) ?> · <?= (int)$r['credits'] ?> credits · ₹<?= number_format($r['paise']/100,2) ?><small> <?= e($r['utr']).' · '.date('d M, h:i A',$r['paid_at']) ?></small></div></div><?php endforeach ?></section></main>
