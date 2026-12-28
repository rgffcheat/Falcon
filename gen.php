<?php
// shared by panel and API. Returns ['lines'=>[...]] or ['error'=>'...']
function make_keys($u,$plan,$count,$src,$name='',$pass='',$dev=1){
  global $db;
  $pl=q("SELECT p.*,pr.name FROM plans p JOIN products pr ON pr.id=p.product WHERE p.id=? AND pr.active=1",[(int)$plan])->fetch();
  if(!$pl) return ['error'=>'Choose a product plan.'];
  $count=(int)$count; if($count<1||$count>500) return ['error'=>'Make 1 to 500 keys at a time.'];
  $custom=$name!==''||$pass!=='';
  if($custom){
    if($count!==1) return ['error'=>'A custom name works for one key only.'];
    if($name!=='' && !preg_match('/^[A-Za-z0-9_.-]{3,30}$/D',$name)) return ['error'=>'Username: 3 to 30 letters or numbers.'];
    if($pass!=='' && !preg_match('/^[A-Za-z0-9_.-]{4,30}$/D',$pass)) return ['error'=>'Password: 4 to 30 letters or numbers.'];
    if($name!=='' && q("SELECT 1 FROM keys WHERE code=?",[$name])->fetch()) return ['error'=>'That username is taken.'];
  }
  $dev=$u['role']==='admin'?max(0,min(1000,(int)$dev)):1; // 0 = unlimited
  $cost=$pl['price']*$count; $lines=[];
  $db->beginTransaction();
  try{
    if($u['role']!=='admin' && !$u['unlimited'] && !q("UPDATE users SET credits=credits-? WHERE id=? AND credits>=?",[$cost,$u['id'],$cost])->rowCount()){
      $db->rollBack(); return ['error'=>"Not enough credits. You need $cost."];
    }
    $tries=0;
    while(count($lines)<$count){
      if(++$tries>$count*20) throw new Exception('no free username');
      $n=$name!==''?$name:(string)random_int(100000,999999);
      $pw=$pass!==''?$pass:(string)random_int(1000,9999);
      if(q("INSERT OR IGNORE INTO keys(code,pass,product,days,owner,source,created,expires,max_dev) VALUES(?,?,?,?,?,?,?,0,?)",[$n,$pw,$pl['product'],$pl['days'],$u['id'],$src,time(),$dev])->rowCount()) $lines[]="$n:$pw";
    }
    $db->commit();
  }catch(Exception $x){$db->rollBack(); return ['error'=>'Could not create keys. Try again.'];}
  return ['lines'=>$lines,'product'=>$pl['name'],'days'=>(int)$pl['days']];
}
function catalog(){
  $out=[];
  foreach(q("SELECT * FROM products WHERE active=1 ORDER BY id LIMIT 1")->fetchAll() as $p)
    $out[]=['id'=>(int)$p['id'],'name'=>$p['name'],'plans'=>q("SELECT id AS plan_id,days,price AS credits FROM plans WHERE product=? ORDER BY days",[$p['id']])->fetchAll()];
  return $out;
}
