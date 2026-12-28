<?php
require 'config.php';
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $ok=isset($_SESSION['pow']) && time()-$_SESSION['pow_t']<120 && str_starts_with(hash('sha256',$_SESSION['pow'].(int)($_POST['n']??-1)),'000');
  unset($_SESSION['pow']);
  if($ok){$_SESSION['human']=true; go('login.php');}
  go('index.php');
}
$_SESSION['pow']=bin2hex(random_bytes(16)); $_SESSION['pow_t']=time();
page_head('Security check','center'); ?>
<form class="card box" method="post"><?= csrf() ?><input type="hidden" name="n" id="n">
<div class="orb"><i><?= ic('key') ?></i></div><h1>Security validation</h1><p id="msg">Please wait a moment</p>
<ul class="ok"><li>Secure connection</li><li>Browser check</li><li>Session protection</li></ul></form>
<script>
(async()=>{
 const li=document.querySelectorAll('li'), start=Date.now();
 if(!window.crypto?.subtle){msg.textContent='Open this site with HTTPS.';return}
 li[0].className='done';
 let i=0;
 for(;;i++){const h=await crypto.subtle.digest('SHA-256',new TextEncoder().encode('<?= $_SESSION['pow'] ?>'+i));const b=new Uint8Array(h);if(b[0]===0&&b[1]<16)break}
 li[1].className='done'; n.value=i;
 setTimeout(()=>{li[2].className='done';document.forms[0].submit()},Math.max(0,1300-(Date.now()-start)));
})();
</script>
