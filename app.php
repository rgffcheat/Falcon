<?php
require 'config.php';
$me=q("SELECT * FROM users WHERE id=? AND active=1 AND state='ok'",[$_SESSION['uid']??0])->fetch(); if(!$me) go('login.php');
$admin=$me['role']==='admin';
if($admin){$dh=(string)($_SESSION['admin_device']??'');if(!$dh||!q("SELECT 1 FROM admin_devices WHERE device_hash=? AND user_id=?",[$dh,$me['id']])->fetchColumn()){unset($_SESSION['uid'],$_SESSION['admin_device']);go('login.php');}} $p=$_GET['p']??'home'; $mine=[$me['id'],(int)$admin];
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf(); $a=$_POST['a']??''; $id=(int)($_POST['id']??0); $m='Saved.';
  $own=" WHERE id=? AND (owner=? OR CAST(? AS INTEGER)=1)"; $w=[$id,...$mine];
  $k=$id&&!in_array($a,['delplan','unlimited','cadd','ccut','hold','ban_user','release','del'])?q("SELECT * FROM keys$own",$w)->fetch():null;
  if($k&&in_array($a,['plus','minus'],true)&&q("SELECT state FROM users WHERE id=?",[$k['owner']])->fetchColumn()!=='ok'){$m='Release the reseller first.';$k=null;}
  if($a==='gen'){$r=make_keys($me,$_POST['plan']??0,$_POST['count']??1,'Panel',trim($_POST['name']??''),trim($_POST['pw']??''),$_POST['devices']??1);
    if(isset($r['error'])) $m=$r['error']; else{$_SESSION['new']=$r['lines'];$m=count($r['lines']).' keys made for '.$r['product'].', '.$r['days'].' days.';}}
  elseif($a==='plan'&&$admin){$d=(int)$_POST['days'];$pr=(int)$_POST['price'];
    if($d>0&&$d<=3650&&$pr>=0) q("INSERT INTO plans(product,days,price) VALUES(?,?,?) ON CONFLICT(product,days) DO UPDATE SET price=excluded.price",[(int)$_POST['product'],$d,$pr]); else $m='Check days and credits.';}
  elseif($a==='delplan'&&$admin) q("DELETE FROM plans WHERE id=?",[$id]);
  elseif($a==='unlimited'&&$admin) q("UPDATE users SET unlimited=1-unlimited WHERE id=? AND role='reseller'",[$id]);
  elseif($a==='reset'){
    if(!$k&&!empty($_POST['code'])) $k=q("SELECT * FROM keys WHERE code=? AND (owner=? OR CAST(? AS INTEGER)=1)",[trim($_POST['code']),...$mine])->fetch();
    if($k){q("DELETE FROM devices WHERE key_id=?",[$k['id']]);$m='Device reset.';}else $m='Key not found.';
  }
  elseif($a==='setdev'&&$k&&$admin) q("UPDATE keys SET max_dev=? WHERE id=?",[max(0,min(1000,(int)$_POST['max'])),$id]);
  elseif($a==='stop'&&$k) q("UPDATE keys SET state=CASE state WHEN 'ok' THEN 'stopped' WHEN 'stopped' THEN 'ok' ELSE state END$own",$w);
  elseif($a==='ban'&&$k&&$admin) q("UPDATE keys SET state=CASE state WHEN 'banned' THEN 'ok' ELSE 'banned' END$own",$w);
  elseif(($a==='plus'||$a==='minus')&&$k&&$admin){
    // only the admin can add time for free
    $n=max(1,min(365,(int)($_POST['days']??1))); $d=$n*86400;
    if($a==='plus'&&!$admin) $m='Only the admin can add days.';
    elseif(!$k['expires']) q("UPDATE keys SET days=MAX(0,days+?) WHERE id=?",[$a==='plus'?$n:-$n,$id]);
    elseif($a==='minus') q("UPDATE keys SET expires=? WHERE id=?",[$k['expires']-$d,$id]);
    else q("UPDATE keys SET expires=? WHERE id=?",[max(time(),$k['expires'])+$d,$id]);
  }
  elseif($a==='edit'&&$k&&$admin){
    $code=trim($_POST['code']??'');
    if(!preg_match('/^[A-Za-z0-9-]{3,40}$/',$code)) $m='Username needs 3 to 40 letters, numbers or dashes.';
    elseif(q("SELECT 1 FROM keys WHERE code=? AND id<>?",[$code,$id])->fetch()) $m='That key already exists.';
    else q("UPDATE keys SET code=?,note=? WHERE id=?",[$code,trim($_POST['note']??''),$id]);
  }
  elseif(in_array($a,['cadd','ccut','hold','ban_user','release','del'],true)&&$admin){
    $amt=max(0,(int)($_POST['amount']??0));
    if(($a==='cadd'||$a==='ccut')&&!$amt) $m='Type a credit amount first.';
    elseif($a==='cadd') q("UPDATE users SET credits=credits+?,deposit=deposit+? WHERE id=? AND role='reseller'",[$amt,$amt,$id]);
    elseif($a==='ccut') q("UPDATE users SET credits=MAX(0,credits-?) WHERE id=? AND role='reseller'",[$amt,$id]);
    elseif($a==='del'){
      if(q("DELETE FROM users WHERE id=? AND role='reseller'",[$id])->rowCount()){
        q("DELETE FROM devices WHERE key_id IN (SELECT id FROM keys WHERE owner=?)",[$id]);
        q("DELETE FROM keys WHERE owner=?",[$id]);
      }
    }
    else set_state($id,['hold'=>'hold','ban_user'=>'ban','release'=>'ok'][$a]);
  }
  elseif($a==='newuser'&&$admin){
    $n=trim($_POST['username']);$pw=$_POST['password'];
    if(strlen($n)<3||strlen($pw)<6||q("SELECT 1 FROM users WHERE username=?",[$n])->fetch()) $m='Not created: use a new username (3+) and a password of 6 or more.';
    else{$cr=max(0,(int)($_POST['credits']??0)); q("INSERT INTO users(username,password,role,token,credits,deposit) VALUES(?,?,'reseller',?,?,?)",[$n,password_hash($pw,PASSWORD_DEFAULT),bin2hex(random_bytes(24)),$cr,$cr]); $m="Reseller $n created.";}
  }
  elseif($a==='toggle'&&$admin) q("UPDATE users SET active=1-active WHERE id=? AND role='reseller'",[$id]);
  elseif($a==='token_rotate') {
    $newToken=bin2hex(random_bytes(32));
    q("UPDATE users SET token=? WHERE id=?",[$newToken,$me['id']]);
    $_SESSION['api_token_notice']='API token regenerated. Copy and store it securely.';
    $m='New API token generated.';
  }
  elseif($a==='pass'){
    if(password_verify($_POST['old'],$me['password'])&&strlen($_POST['new'])>=8) q("UPDATE users SET password=? WHERE id=?",[password_hash($_POST['new'],PASSWORD_DEFAULT),$me['id']]);
    else $m='Check the old password. New one needs 8+ characters.';
  }
  $_SESSION['msg']=$m; go('app.php?p='.urlencode($p).($p==='search'?'&q='.urlencode($_GET['q']??''):''));
}
$all=q("SELECT * FROM keys WHERE owner=? OR CAST(? AS INTEGER)=1 ORDER BY id DESC",$mine)->fetchAll();
$act=array_filter($all,fn($k)=>status($k)==='active');
$dep=$admin?q("SELECT COALESCE(SUM(deposit),0) FROM users")->fetchColumn():$me['deposit'];
$users=$admin?q("SELECT * FROM users WHERE role='reseller' ORDER BY username")->fetchAll():[];
$bal=$admin||$me['unlimited']?'∞':(int)$me['credits'];
$menu=['home'=>['home','Dashboard'],'gen'=>['key','Generate key'],'history'=>['clock','Key history']];
if($admin) $menu+=['products'=>['coin','Days & prices'],'search'=>['key','Key search'],'resellers'=>['user','My resellers']];
$menu+=['api'=>['code','API & docs'],'settings'=>['user','Settings']];
function reseller_box($u){ $s=$u['state']; ?>
<form class="card" method="post"><?php hid('', $u['id']) ?><h2><?= e($u['username']) ?></h2><p><?= $u['unlimited']?'Unlimited':(int)$u['credits'].' credits' ?>, <?= $s==='ok'?'active':($s==='hold'?'on hold':'banned') ?></p>
<input name="amount" type="number" min="1" placeholder="Credit amount"><div class="two"><button name="a" value="cadd">+ Add credit</button><button name="a" value="ccut">− Cut credit</button>
<?php if($s==='ok'):?><button name="a" value="hold">Hold</button><button name="a" value="ban_user">Ban</button><?php else:?><button name="a" value="release">Release</button><button name="a" value="<?= $s==='hold'?'ban_user':'hold' ?>"><?= $s==='hold'?'Ban':'Hold' ?></button><?php endif ?>
<button name="a" value="unlimited"><?= $u['unlimited']?'Remove unlimited':'Unlimited' ?></button><button name="a" value="del" onclick="return confirm('Delete this reseller and all their keys?')">Delete</button></div></form>
<?php }
function hid($a='',$id=0){echo csrf().($id?'<input type="hidden" name="id" value="'.$id.'">':'');}
page_head('Falcon Cheats'); ?>
<aside id="side"><div class="brand">Falcon Cheats</div><p><?= e($me['username']) ?>, <?= e($me['role']) ?></p><p>Balance: <code><?= $bal ?></code></p>
<?php foreach($menu as $u=>[$i,$label]):?><a class="<?= $p===$u?'on':'' ?>" href="?p=<?= $u ?>"><?= ic($i).$label ?></a><?php endforeach; if($admin):?><a href="backup.php"><?= ic('code') ?>Database backup</a><?php endif ?>
<form method="post" action="logout.php"><?= csrf() ?><button>Log out</button></form></aside>
<header><button aria-label="Menu" onclick="event.stopPropagation();side.classList.toggle('open')"><?= ic('menu') ?></button><h2 style="margin:0"><?= e($menu[$p][1]??'Dashboard') ?></h2></header>
<main onclick="side.classList.remove('open')">
<?php if(!empty($_SESSION['msg'])):?><div class="msg"><?= e($_SESSION['msg']);unset($_SESSION['msg']) ?></div><?php endif ?>
<?php if($p==='gen'): $new=$_SESSION['new']??[]; unset($_SESSION['new']); ?>
<?php if($new):?><section class="card"><h2><?= count($new) ?> new keys</h2><textarea id="made" rows="8" readonly><?= e(implode("\n",$new)) ?></textarea><button onclick="copy(made.value,this)">Copy all</button></section><?php endif ?>
<form class="card genform" method="post"><h2>Key generator</h2><?php hid() ?><label>Choose days</label><select name="plan" required><?php foreach(catalog() as $pr) foreach($pr['plans'] as $pl) echo '<option value="'.$pl['plan_id'].'">'.$pl['days'].' days, '.$pl['credits'].' credits</option>'; ?></select>
<label>How many keys</label><input name="count" type="number" min="1" max="500" value="1">
<label>Enter your username</label><input name="name" placeholder="Empty = random number">
<label>Enter your password</label><input name="pw" placeholder="Empty = random number">
<?php if($admin):?><label>Devices per key (0 = unlimited)</label><input name="devices" type="number" min="0" max="1000" value="1"><?php endif ?>
<button name="a" value="gen">Generate your key</button></form>
<?php elseif($p==='products'&&$admin):?>
<?php foreach(q("SELECT * FROM products ORDER BY id LIMIT 1")->fetchAll() as $pr):?><section class="card"><h2><?= e($pr['name']) ?></h2><details><summary>App secret</summary><code style="overflow-wrap:anywhere"><?= e($pr['secret']) ?></code></details>
<?php foreach(q("SELECT * FROM plans WHERE product=? ORDER BY days",[$pr['id']])->fetchAll() as $pl):?><form class="item" method="post"><?php hid('',$pl['id']) ?><div><?= (int)$pl['days'] ?> days, <?= (int)$pl['price'] ?> credits</div><button name="a" value="delplan">Remove</button></form><?php endforeach ?>
<form method="post"><?php hid() ?><input type="hidden" name="product" value="<?= $pr['id'] ?>"><div class="two"><input name="days" type="number" min="1" placeholder="Days" required><input name="price" type="number" min="0" placeholder="Credits" required></div><button name="a" value="plan">Save plan</button></form></section><?php endforeach ?>
<?php elseif($p==='search'&&$admin): $s=trim(explode(':',(string)($_GET['q']??''))[0]); ?>
<form class="card" method="get"><h2>Key search</h2><input type="hidden" name="p" value="search"><input name="q" value="<?= e($s) ?>" placeholder="Key username or user:pass" required><button>Search</button></form>
<?php if($s!==''): $f1=q("SELECT * FROM keys WHERE code=?",[$s])->fetch(); if(!$f1) echo '<div class="msg">No key found.</div>'; else { $o=q("SELECT * FROM users WHERE id=?",[$f1['owner']])->fetch(); ?>
<section class="card"><h2><?= e($f1['code'].':'.$f1['pass']) ?></h2><p>Status: <?= e(status($f1)) ?></p><p>Made <?= date('d M Y, h:i A',$f1['created']) ?> by <?= e($o['username']??'deleted account') ?> (<?= e($f1['source']) ?>)</p></section>
<?php if($o&&$o['role']==='reseller') reseller_box($o); } endif ?>
<?php elseif($p==='resellers'&&$admin):?>
<form class="card" method="post"><h2>New reseller</h2><?php hid() ?><input name="username" placeholder="Username" required><input name="password" type="password" placeholder="Password (6+)" required><input name="credits" type="number" min="0" placeholder="Starting credit"><button name="a" value="newuser">Add reseller</button></form>
<?php foreach($users as $u) reseller_box($u); if(!$users){ echo '<p>No resellers yet.</p>'; } ?>
<?php elseif($p==='api'):
$apiUrl=((!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http').'://'.($_SERVER['HTTP_HOST']??'YOUR-DOMAIN').rtrim(dirname($_SERVER['SCRIPT_NAME']??'/'),'/').'/api.php';
$apiToken=(string)$me['token'];
$apiDocsText="FALCON CHEATS — RESELLER API DOCUMENTATION\n\nBase URL: $apiUrl\nAuthentication: token parameter OR Authorization: Bearer YOUR_API_TOKEN\nMethod: POST; Content-Type: application/json or application/x-www-form-urlencoded\n\n1) CONNECT / LIST PRODUCTS AND PLANS\naction=connect\ntoken=YOUR_API_TOKEN\nReturns reseller balance and all products/plans (plan_id, days, credits).\n\n2) GENERATE KEY\naction=create\ntoken=YOUR_API_TOKEN\nplan_id=PLAN_ID\ncount=1\nOptional: username, password, devices. Server deducts plan credits. Insufficient balance returns an error and creates no key.\n\n3) RESET DEVICE BY KEY USERNAME\naction=reset\ntoken=YOUR_API_TOKEN\nusername=KEY_USERNAME\nRemoves registered device IDs for that reseller's key.\n\n4) STOP / START KEY (own keys only)\naction=stop\ntoken=YOUR_API_TOKEN\nusername=KEY_USERNAME\nCalling again toggles stopped / active. Resellers can only stop or restart their own keys.\n\n5) APP LOGIN (first successful login starts expiry timer)\naction=login\napp_secret=PRODUCT_APP_SECRET\nusername=KEY_USERNAME\npassword=KEY_PASSWORD\ndevice=UNIQUE_DEVICE_ID\nUse action=check with the same fields to verify an existing device session.\n\nExample JSON connect: {\"action\":\"connect\",\"token\":\"YOUR_API_TOKEN\"}\nExample cURL: curl -X POST '$apiUrl' -H 'Content-Type: application/json' -d '{\"action\":\"connect\",\"token\":\"YOUR_API_TOKEN\"}'\n\nSecurity: Keep API tokens private. Regenerating a token immediately invalidates the previous token. Never put reseller tokens in public client-side apps.\n";
$apiDocsHtml='<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Falcon Cheats API Documentation</title><style>body{font:16px system-ui;max-width:900px;margin:32px auto;padding:0 18px;background:#0b100c;color:#e9f4e9}h1,h2{color:#b7f83b}pre,code{background:#151e16;padding:12px;border-radius:8px;white-space:pre-wrap;overflow-wrap:anywhere}a{color:#b7f83b}</style></head><body><h1>Falcon Cheats — Reseller API</h1><p><b>Base URL:</b> '.e($apiUrl).'</p><p>All reseller endpoints use POST and accept JSON or form data. Authenticate with <code>token</code> or an Authorization Bearer header.</p><h2>Connect / List plans</h2><pre>action=connect\ntoken=YOUR_API_TOKEN</pre><h2>Generate key</h2><pre>action=create\ntoken=YOUR_API_TOKEN\nplan_id=PLAN_ID\ncount=1</pre><p>Optional: username, password, devices. Plan credits are deducted automatically; insufficient balance creates no key.</p><h2>Reset device</h2><pre>action=reset\ntoken=YOUR_API_TOKEN\nusername=KEY_USERNAME</pre><h2>Stop / start key</h2><pre>action=stop\ntoken=YOUR_API_TOKEN\nusername=KEY_USERNAME</pre><p>Calling stop again toggles the key back to active. Resellers can only manage their own keys.</p><h2>App login</h2><pre>action=login\napp_secret=PRODUCT_APP_SECRET\nusername=KEY_USERNAME\npassword=KEY_PASSWORD\ndevice=UNIQUE_DEVICE_ID</pre><p>The expiry timer starts on the first successful login. Use action=check to verify an existing device session.</p><h2>Example cURL</h2><pre>curl -X POST '.e($apiUrl).' -H "Content-Type: application/json" -d \'{"action":"connect","token":"YOUR_API_TOKEN"}\'</pre><p>Keep tokens private. Regenerating a token invalidates the old one.</p></body></html>';
?>
<section class="card api-shell">
  <h2>Reseller API Center</h2><p>Connect your website, Telegram bot or reseller panel. Manage your private token and integrate Falcon Cheats automatically.</p>
  <div class="two api-cards">
    <button type="button" class="api-tile" onclick="openApiPanel('token-panel')"><b>API TOKEN</b><small>Generate · Show · Copy</small></button>
    <button type="button" class="api-tile" onclick="openApiPanel('docs-panel')"><b>API DOCUMENTATION</b><small>Endpoints · Examples · Downloads</small></button>
  </div>
  <section class="api-panel" id="token-panel" hidden><h3>API Token</h3><p class="muted">Your token is hidden automatically whenever this page is opened.</p>
    <div class="api-secret"><code id="apiToken" data-token="<?= e($apiToken) ?>">••••••••••••••••••••••••••••••••</code><button type="button" class="secondary" id="toggleToken" onclick="toggleApiToken()">Show token</button><button type="button" onclick="copy(document.getElementById('apiToken').dataset.token,this)">Copy</button></div>
    <form method="post" onsubmit="return confirm('Generate a new API token? The old token will stop working immediately.')"><?php hid() ?><button name="a" value="token_rotate">Generate new API token</button></form>
    <p class="muted">Keep this token private. Anyone who has it can spend your reseller credits and reset your keys. After generating a new token, use the new token in every integration.</p>
  </section>
  <section class="api-panel" id="docs-panel" hidden><h3>API Documentation</h3><p>Base URL</p><div class="api-secret"><code id="apiBase"><?= e($apiUrl) ?></code><button type="button" onclick="copy(<?= json_encode($apiUrl) ?>,this)">Copy URL</button></div>
    <div class="api-downloads"><button type="button" onclick="downloadApiDoc('txt')">Download TXT</button><button type="button" onclick="downloadApiDoc('html')">Download HTML</button></div>
    <details class="api-doc" open><summary>01 · Connect and get all products / plans</summary><p>Returns account balance, product details and every available plan with plan_id, days and credits. Your integration can load plans automatically and set its own retail prices.</p><pre id="apiConnect">POST <?= e($apiUrl) ?>
action=connect
token=YOUR_API_TOKEN</pre><button type="button" class="secondary" onclick="copy(document.getElementById('apiConnect').textContent,this)">Copy endpoint</button></details>
    <details class="api-doc"><summary>02 · Generate key (deduct credits)</summary><p>Use a valid plan_id returned by connect. Optional fields: username, password and devices. The server deducts credits using the selected plan. If the balance is insufficient, no key is generated.</p><pre id="apiCreate">POST <?= e($apiUrl) ?>
action=create
token=YOUR_API_TOKEN
plan_id=PLAN_ID
count=1
username=OPTIONAL_USERNAME
password=OPTIONAL_PASSWORD
devices=1</pre><button type="button" class="secondary" onclick="copy(document.getElementById('apiCreate').textContent,this)">Copy endpoint</button></details>
    <details class="api-doc"><summary>03 · Reset device by key username</summary><p>Removes registered device IDs for a key owned by the authenticated reseller, allowing a new device to log in.</p><pre id="apiReset">POST <?= e($apiUrl) ?>
action=reset
token=YOUR_API_TOKEN
username=KEY_USERNAME</pre><button type="button" class="secondary" onclick="copy(document.getElementById('apiReset').textContent,this)">Copy endpoint</button></details>
    <details class="api-doc"><summary>04 · Stop / start key</summary><p>Stops a key or starts it again. A reseller can only change keys owned by their account. This endpoint does not edit, ban or delete keys.</p><pre id="apiStop">POST <?= e($apiUrl) ?>
action=stop
token=YOUR_API_TOKEN
username=KEY_USERNAME</pre><button type="button" class="secondary" onclick="copy(document.getElementById('apiStop').textContent,this)">Copy endpoint</button></details>
    <details class="api-doc"><summary>05 · App login / device verification</summary><p>The first successful login activates the key and starts its expiry timer. Use action=check to verify an existing device session without registering a new device.</p><pre id="apiLogin">POST <?= e($apiUrl) ?>
action=login
app_secret=PRODUCT_APP_SECRET
username=KEY_USERNAME
password=KEY_PASSWORD
device=UNIQUE_DEVICE_ID</pre><button type="button" class="secondary" onclick="copy(document.getElementById('apiLogin').textContent,this)">Copy endpoint</button></details>
    <details class="api-doc"><summary>06 · Authentication, request format and response</summary><pre id="apiAuth">Authorization: Bearer YOUR_API_TOKEN
Content-Type: application/json

{"action":"connect","token":"YOUR_API_TOKEN"}</pre><button type="button" class="secondary" onclick="copy(document.getElementById('apiAuth').textContent,this)">Copy example</button><p>Requests accept JSON or standard form data. All responses are JSON and include <code>ok</code>. Common HTTP errors: 401 invalid token/login, 403 access or device denied, 404 unknown action/key, 422 invalid fields or insufficient balance, 429 rate limited.</p></details>
    <details class="api-doc"><summary>07 · cURL example</summary><pre id="apiCurl">curl -X POST '<?= e($apiUrl) ?>' \\
  -H 'Content-Type: application/json' \\
  -d '{"action":"connect","token":"YOUR_API_TOKEN"}'</pre><button type="button" class="secondary" onclick="copy(document.getElementById('apiCurl').textContent,this)">Copy cURL</button></details>
    <p class="muted">Security: Never publish reseller tokens in browser-side JavaScript or public repositories. Regenerating your token immediately invalidates the previous token.</p>
  </section>
</section>
<script>
const apiDocText=<?= json_encode($apiDocsText,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>;
const apiDocHtml=<?= json_encode($apiDocsHtml,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>;
function openApiPanel(id){document.querySelectorAll('.api-panel').forEach(p=>p.hidden=p.id!==id);document.getElementById(id).scrollIntoView({behavior:'smooth',block:'start'});}
function toggleApiToken(){const el=document.getElementById('apiToken'),b=document.getElementById('toggleToken');const show=b.dataset.show!=='1';el.textContent=show?el.dataset.token:'••••••••••••••••••••••••••••••••';b.textContent=show?'Hide token':'Show token';b.dataset.show=show?'1':'0';}
function downloadApiDoc(type){const content=type==='html'?apiDocHtml:apiDocText;const blob=new Blob([content],{type:type==='html'?'text/html;charset=utf-8':'text/plain;charset=utf-8'});const url=URL.createObjectURL(blob);const a=document.createElement('a');a.href=url;a.download='falcon-cheats-api-documentation.'+type;a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);}
</script>
<?php elseif($p==='settings'):?>
<form class="card" method="post"><h2>Change password</h2><?php hid() ?><input name="old" type="password" placeholder="Old password" required><input name="new" type="password" placeholder="New password (8+)" required><button name="a" value="pass">Change password</button></form>
<?php elseif($p==='history'):?>
<section class="card"><input id="find" placeholder="Search key, source, date or status"><div class="wide"><table><tr><th>KEY</th><th>SRC</th><th>CREATED</th><th>EXPIRES</th><th>STATUS</th><th>DEVICES</th><th>ACTIONS</th><?php if($admin):?><th>DAYS</th><th>EDIT</th><?php endif ?></tr>
<?php foreach($all as $k):?><tr class="row"><td><code><?= e($k['code'].($k['pass']?':'.$k['pass']:'')) ?></code></td><td><span class="tag"><?= e($k['source']) ?></span></td><td><?= date('d M Y, h:i A',$k['created']) ?></td><td><?= ($k['expires']?date('d M Y, h:i A',$k['expires']):(int)$k['days'].' days after first login') ?></td><td><?= e(status($k)) ?></td><td><?php $deviceRows=q("SELECT device FROM devices WHERE key_id=? ORDER BY at",[$k['id']])->fetchAll(); $used=count($deviceRows); echo $used.' / '.((int)$k['max_dev']?:'∞'); foreach($deviceRows as $dr) echo '<div><code>'.e($dr['device']).'</code></div>'; if(!$used) echo '<small>No device logged in</small>'; if($admin):?><form method="post"><?php hid('', $k['id']) ?><input type="number" name="max" min="0" value="<?= (int)$k['max_dev'] ?>"><button name="a" value="setdev">Set</button></form><?php endif ?></td>
<td><form method="post"><?php hid('', $k['id']) ?><?php if($admin):?><button type="button" onclick="copy('<?= e($k['code'].($k['pass']?':'.$k['pass']:'')) ?>',this)">Copy</button><?php endif ?><button name="a" value="reset">Reset</button><button name="a" value="stop"><?= $k['state']==='stopped'?'Start':'Stop' ?></button><?php if($admin):?><button name="a" value="ban"><?= $k['state']==='banned'?'Unban':'Ban' ?></button><?php endif ?></form></td>
<?php if($admin):?><td><form method="post"><?php hid('', $k['id']) ?><input type="number" name="days" value="1" min="1" max="365"><button name="a" value="plus">+ Add</button><button name="a" value="minus">− Cut</button></form></td>
<td><form method="post"><?php hid('', $k['id']) ?><input name="code" value="<?= e($k['code']) ?>"><input name="note" value="<?= e($k['note']) ?>" placeholder="Note"><button name="a" value="edit">Save</button></form></td><?php endif ?></tr><?php endforeach ?></table></div>
<p><?= count($all) ?> keys in total. Swipe sideways for details.</p></section>
<section class="card"><h2>Plain text keys</h2><div class="two"><select id="st"><option value="">All status</option><option>unused</option><option>active</option><option>expired</option><option>stopped</option><option>hold</option><option>banned</option></select><select id="num"><option value="10">Last 10</option><option value="50">Last 50</option><option value="100000">All</option></select></div>
<button onclick="get()">Get keys</button><textarea id="out" rows="8" readonly placeholder="Keys appear here, one per line"></textarea><div class="two"><button onclick="copy(pick().map(k=>k.c).join('\n'),this)">Copy all</button><button onclick="save()">Download .txt</button></div></section>
<?php else:?>
<section class="card"><p>Welcome back</p><h1><?= e($me['username']) ?></h1><div class="bal"><span><?= ic('coin') ?> Credits</span><b><?= $bal ?></b></div><a class="go" href="?p=gen">Generate new key</a></section>
<div class="stats"><?php foreach([['key',count(array_filter($act,fn($k)=>$k['created']>=strtotime('today'))),'Active today'],['clock',count($act),'Total active'],['code',count($all),'Total keys'],['coin',$dep,'Total deposit']] as [$i,$n,$l]):?><div class="card"><?= ic($i) ?><b><?= (int)$n ?></b><?= $l ?></div><?php endforeach ?></div>
<section class="card"><h2>Recent keys</h2><?php foreach(array_slice($all,0,6) as $k):?><div class="item"><?= ic('key') ?><div><code><?= e($k['code'].($k['pass']?':'.$k['pass']:'')) ?></code><small><?= e($k['source']) ?>, <?= date('d M, h:i A',$k['created']) ?></small></div><button onclick="copy('<?= e($k['code'].($k['pass']?':'.$k['pass']:'')) ?>',this)">Copy</button></div><?php endforeach; if(!$all) echo '<p>No keys yet.</p>' ?><p style="margin-top:10px"><a href="?p=history" style="color:var(--g)">View all keys</a></p></section>
<?php endif ?></main>
<script>
const K=<?= json_encode(array_map(fn($k)=>['c'=>$k['code'].($k['pass']?':'.$k['pass']:''),'d'=>date('d-m-Y h:i A',$k['created']),'x'=>$k['expires']?date('d-m-Y h:i A',$k['expires']):'not started','s'=>status($k),'r'=>$k['source']],$all),JSON_HEX_TAG|JSON_HEX_APOS) ?>;
function pick(){return K.filter(k=>!st.value||k.s===st.value).slice(0,+num.value)}
function get(){out.value=pick().map(k=>k.c).join('\n')||'No keys found.'}
function save(){const t=pick().map(k=>`${k.c} | created ${k.d} | expires ${k.x} | ${k.r} | ${k.s}`).join('\r\n');const a=document.createElement('a');a.href=URL.createObjectURL(new Blob([t],{type:'text/plain'}));a.download='keys.txt';a.click()}
function copy(t,b){if(!t)return;const old=b.textContent,done=()=>{b.textContent='Copied';setTimeout(()=>b.textContent=old,1200)};
 if(navigator.clipboard)return navigator.clipboard.writeText(t).then(done);const a=document.createElement('textarea');a.value=t;document.body.append(a);a.select();document.execCommand('copy');a.remove();done()}
document.getElementById('find')?.addEventListener('input',e=>document.querySelectorAll('.row').forEach(r=>r.hidden=!r.textContent.toLowerCase().includes(e.target.value.toLowerCase())));
</script>
