<?php
// FamPay auto verification: reads "money received" mails from Gmail over IMAP.
function fp_ready(){return setting('fp_on')==='1'&&setting('fp_upi')!==''&&setting('fp_gmail')!==''&&setting('fp_pw')!==''&&(int)setting('price')>0;}
function imap_cmd($f,$cmd){
  static $n=0; $tag='a'.(++$n); fwrite($f,"$tag $cmd\r\n"); $out=''; $lit=[];
  while(($l=fgets($f))!==false){
    if(preg_match('/\{(\d+)\}\r\n$/',$l,$m)){$b='';while(strlen($b)<$m[1]&&!feof($f)){$c=fread($f,$m[1]-strlen($b));if($c===false||$c==='')break;$b.=$c;}$lit[]=$b;continue;}
    if(str_starts_with($l,"$tag ")){if(!str_starts_with($l,"$tag OK")) throw new Exception('Gmail refused the request');return [$out,$lit];}
    $out.=$l;
  }
  throw new Exception('Gmail connection lost');
}
function fp_fetch(){
  $f=@stream_socket_client('ssl://imap.gmail.com:993',$en,$es,10);
  if(!$f) throw new Exception('Cannot reach Gmail');
  stream_set_timeout($f,15);
  try{
    fgets($f);
    imap_cmd($f,'LOGIN "'.setting('fp_gmail').'" "'.setting('fp_pw').'"');
    imap_cmd($f,'EXAMINE INBOX');
    [$out]=imap_cmd($f,'UID SEARCH SINCE '.gmdate('d-M-Y',time()-86400).' FROM "fam"');
    if(!preg_match('/\* SEARCH([\d ]*)/',$out,$m)||trim($m[1])==='') return [];
    $ids=array_slice(explode(' ',trim($m[1])),-40);
    return imap_cmd($f,'UID FETCH '.implode(',',$ids).' (BODY.PEEK[])')[1];
  } finally { fclose($f); }
}
function mail_parts($raw){
  [$head,$body]=array_pad(preg_split("/\r?\n\r?\n/",$raw,2),2,'');
  $h=[]; foreach(preg_split("/\r?\n/",preg_replace("/\r?\n[ \t]+/",' ',$head)) as $l){$p=explode(':',$l,2);if(isset($p[1]))$h[strtolower($p[0])][]=trim($p[1]);}
  return [$h,$body];
}
function mail_text($raw,$depth=0){
  [$h,$body]=mail_parts($raw); $type=$h['content-type'][0]??'text/plain';
  if(stripos($type,'multipart/')===0 && $depth<4 && preg_match('/boundary="?([^";]+)/i',$type,$m)){
    $t=''; foreach(array_slice(explode('--'.$m[1],$body),1) as $part) $t.=' '.mail_text(ltrim($part,"\r\n"),$depth+1); return $t;
  }
  if(stripos($type,'text/')!==0) return '';
  $enc=strtolower($h['content-transfer-encoding'][0]??'');
  if($enc==='base64') $body=base64_decode($body); elseif($enc==='quoted-printable') $body=quoted_printable_decode($body);
  return html_entity_decode(strip_tags(str_replace('<',' <',preg_replace('/<style.*?<\/style>/is',' ',$body))),ENT_QUOTES,'UTF-8');
}
// returns a payment only for a real, authenticated FamPay "received" mail
function fp_parse($raw){
  [$h]=mail_parts($raw);
  $from=mb_decode_mimeheader($h['from'][0]??''); $subj=mb_decode_mimeheader($h['subject'][0]??'');
  if(!preg_match('/<?([^<>\s]+)@([A-Za-z0-9.-]+)>?\s*$/',$from,$m)) return null;
  $got=strtolower($m[2]); $want=setting('fp_domain','famapp.in');
  if($got!==$want && !str_ends_with($got,'.'.$want)){save_setting('fp_rejected',$got);return null;}
  // only the header Gmail itself added (the first one) is trusted
  $auth=strtolower($h['authentication-results'][0]??''); $d=preg_quote($want,'/');
  if(!str_starts_with($auth,'mx.google.com')) return null;
  if(!preg_match("/dmarc=pass[^;]*header\.from=([a-z0-9.-]*\.)?$d(?![a-z0-9.-])/",$auth) && !preg_match("/dkim=pass[^;]*header\.i=@([a-z0-9.-]*\.)?$d(?![a-z0-9.-])/",$auth)) return null;
  $text=preg_replace('/\s+/u',' ',$subj.' '.mail_text($raw));
  if(!preg_match('/(received|credited|paid you|sent you|payment from)/i',$text) || preg_match('/(debited|you paid|you sent|paid to|sent to)/i',$subj)) return null;
  if(!preg_match('/(?:₹|Rs\.?|INR)\s*([\d,]+(?:\.\d{1,2})?)/iu',$text,$a)) return null;
  $ts=strtotime($h['date'][0]??''); if(!$ts) return null;
  $key=sha1($h['message-id'][0]??$raw);
  return ['key'=>$key,'paise'=>(int)round((float)str_replace(',','',$a[1])*100),'ts'=>$ts,'utr'=>preg_match('/\b\d{12}\b/',$text,$u)?$u[0]:'MSG'.substr($key,0,12)];
}
function fp_scan(){
  global $db;
  if(!fp_ready()||!q("SELECT 1 FROM topups WHERE status='pending' AND deadline>?",[time()-300])->fetchColumn()) return;
  $lock=fopen(__DIR__.'/data/fp.lock','c'); if(!flock($lock,LOCK_EX|LOCK_NB)) return;
  try{
    if(time()-(int)setting('fp_last','0')<5) return;
    save_setting('fp_last',time());
    foreach(fp_fetch() as $raw){
      $p=fp_parse($raw); if(!$p) continue;
      $db->exec('BEGIN IMMEDIATE');
      $t=q("SELECT * FROM topups WHERE status='pending' AND paise=? AND created<=? AND deadline>=?",[$p['paise'],$p['ts']+30,$p['ts']-300])->fetch();
      if($t && q("INSERT OR IGNORE INTO paid_mails(k) VALUES(?)",[$p['key']])->rowCount()){
        q("UPDATE topups SET status='paid',utr=?,paid_at=? WHERE id=?",[$p['utr'],time(),$t['id']]);
        q("UPDATE users SET credits=credits+?,deposit=deposit+? WHERE id=?",[$t['credits'],$t['credits'],$t['uid']]);
      }
      $db->exec('COMMIT');
    }
    save_setting('fp_err','');
  }catch(Exception $x){ try{$db->exec('ROLLBACK');}catch(Exception $y){} save_setting('fp_err',$x->getMessage()); }
  finally{ flock($lock,LOCK_UN); }
}
