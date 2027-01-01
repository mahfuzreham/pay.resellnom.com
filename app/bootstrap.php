<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app.php';
require_once __DIR__.'/BkashTokenized.php';
function json_response(array $data,int $status=200):never{http_response_code($status);header('Content-Type: application/json');echo json_encode($data,JSON_UNESCAPED_SLASHES);exit;}
function bearer():string{$h=$_SERVER['HTTP_AUTHORIZATION']??'';return preg_match('/Bearer\s+(.+)/i',$h,$m)?trim($m[1]):'';}
function decrypt_secret(string $v):string{$raw=base64_decode($v,true);$k=hex2bin($_ENV['APP_KEY']??'');if(!$raw||strlen($raw)<49||!$k||strlen($k)!==32)throw new RuntimeException('Invalid encrypted credentials');$iv=substr($raw,0,16);$mac=substr($raw,16,32);$c=substr($raw,48);if(!hash_equals($mac,hash_hmac('sha256',$iv.$c,$k,true)))throw new RuntimeException('Credential integrity check failed');$out=openssl_decrypt($c,'aes-256-cbc',$k,OPENSSL_RAW_DATA,$iv);if($out===false)throw new RuntimeException('Credential decryption failed');return $out;}
