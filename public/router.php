<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/api.php') {require __DIR__.'/api.php';return;}
if(preg_match('#^/assets/product-[0-9]+\.jpg$#',$path)){require __DIR__.'/../app/bootstrap.php';if(admin()['role']!=='admin')fail('Administrator access required.',403);$file=__DIR__.'/../app/originals/'.basename($path);if(is_file($file)){header('Content-Type:image/jpeg');header('Cache-Control:private,no-store');readfile($file);exit;}http_response_code(404);exit;}
if(preg_match('#^/assets/[a-zA-Z0-9._-]+$#',$path)&&is_file(__DIR__.$path))return false;
if($path==='/robots.txt') {header('Content-Type:text/plain');echo "User-agent: *\nDisallow: /api.php\nDisallow: /#/admin\n";return;}
require __DIR__.'/index.php';
