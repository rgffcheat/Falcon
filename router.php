<?php
// Only these files are public. Everything else, including the database, is 404.
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/') $path='/index.php';
// login URL for login.sh and apps
if($path==='/api/login'){$_POST['action']='login';require __DIR__.'/api.php';exit;}
if(!in_array($path,['/index.php','/login.php','/app.php','/logout.php','/backup.php','/api.php','/verify.php','/security.php','/buy.php','/gateway.php','/style.css'],true)){http_response_code(404);exit('Not found');}
if($path==='/style.css'){header('Content-Type: text/css');readfile(__DIR__.'/style.css');exit;}
require __DIR__.$path;
