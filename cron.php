<?php
require 'config.php';
$secret=(string)($_GET['key']??'');
if(!$secret||!hash_equals(setting('cron_secret',''),$secret)){http_response_code(403);exit('Forbidden');}
maybe_auto_backup();header('Content-Type: text/plain');echo 'Scheduler checked at '.date('c');
