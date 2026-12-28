<?php
require 'config.php';
$me=current_user(); if(!$me) go('login.php');
if($me['role']!=='reseller') go('app.php');
$price=(int)setting('price'); $min=max(1,(int)setting('min_credits','1')); $msg='';
if(isset($_GET['check'])){
  fp_scan();
  exit((string)q("SELECT status FROM topups WHERE id=? AND uid=?",[(int)$_GET['check'],$me['id']])->fetchColumn());
}
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf(); $c=(int)($_POST['credits']??0);
  if(!fp_ready()) $msg='Payments are off right now.';
  elseif($c<$min||$c>100000) $msg="Buy $min to 100000 credits.";
  elseif(q("SELECT COUNT(*) FROM topups WHERE uid=? AND status='pending' AND deadline>?",[$me['id'],time()])->fetchColumn()>=3) $msg='You already have 3 open payments. Wait a few minutes.';
  else{
    // each open order gets its own amount, so one mail can match only one order
    $db->exec('BEGIN IMMEDIATE'); $paise=$c*$price; $i=0;
    while($i<100 && q("SELECT 1 FROM topups WHERE paise=? AND deadline>?",[$paise+$i,time()-600])->fetchColumn()) $i++;
    if($i<100){q("INSERT INTO topups(uid,credits,paise,status,created,deadline) VALUES(?,?,?,'pending',?,?)",[$me['id'],$c,$paise+$i,time(),time()+300]);$id=$db->lastInsertId();$db->exec('COMMIT');go("buy.php?id=$id");}
    $db->exec('ROLLBACK'); $msg='Busy, try again in a minute.';
  }
}
$t=q("SELECT * FROM topups WHERE id=? AND uid=?",[(int)($_GET['id']??0),$me['id']])->fetch();
page_head('Add credits'); ?>
<header><a class="go" href="app.php">Back</a><h2 style="margin:0">Add credits</h2></header><main>
<?php if($msg):?><div class="msg"><?= e($msg) ?></div><?php endif ?>
<?php if($t): $amt=number_format($t['paise']/100,2,'.',''); ?>
<section class="card" style="text-align:center"><h2><?= (int)$t['credits'] ?> credits · ₹<?= $amt ?></h2>
<?php if($t['status']==='paid'):?><p>✅ Payment successful. Credits added.</p><p>UTR: <?= e($t['utr']) ?><br><?= date('d M Y, h:i A',$t['paid_at']) ?><br>New balance: <?= (int)$me['credits'] ?> credits</p>
<?php elseif($t['deadline']<time()):?><p>This QR has expired. If you already paid, wait 2 minutes and reload. Otherwise create a new one.</p>
<?php else: $uri='upi://pay?pa='.rawurlencode(setting('fp_upi')).'&pn='.rawurlencode(setting('fp_shop','Store')).'&am='.$amt.'&cu=INR&tn=TOPUP'.$t['id']; ?>
<div id="qr" style="background:#fff;padding:12px;display:inline-block"></div><p>Pay exactly <b>₹<?= $amt ?></b> within 5 minutes.</p><a class="go" href="<?= e($uri) ?>">Open UPI app</a><p>Waiting for payment…</p>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>new QRCode(document.getElementById('qr'),{text:<?= json_encode($uri) ?>,width:220,height:220});
const end=Date.now()+<?= max(0,$t['deadline']+120-time())*1000 ?>;
const timer=setInterval(async()=>{const s=await (await fetch('buy.php?check=<?= (int)$t['id'] ?>')).text();if(s==='paid'||Date.now()>end){clearInterval(timer);location.reload()}},6000)</script>
<?php endif ?></section>
<?php endif ?>
<form class="card" method="post" action="buy.php"><h2>Buy credits</h2><?= csrf() ?><p>1 credit = ₹<?= number_format($price/100,2) ?></p><input type="number" name="credits" min="<?= $min ?>" max="100000" placeholder="How many credits" required oninput="sum.textContent=(this.value*<?= $price ?>/100).toFixed(2)"><p>Total: ₹<b id="sum">0.00</b></p><button>Confirm</button></form>
<section class="card"><h2>Payments</h2><?php foreach(q("SELECT * FROM topups WHERE uid=? ORDER BY id DESC LIMIT 20",[$me['id']]) as $r):?><div class="item"><div><a href="buy.php?id=<?= (int)$r['id'] ?>" style="color:var(--g)"><?= (int)$r['credits'] ?> credits · ₹<?= number_format($r['paise']/100,2) ?></a><small> <?= date('d M, h:i A',$r['created']).' · '.($r['status']==='paid'?'paid':($r['deadline']<time()?'expired':'pending')) ?></small></div></div><?php endforeach ?></section></main>
