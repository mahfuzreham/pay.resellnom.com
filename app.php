<?php
declare(strict_types=1);
session_start();
$configFile=__DIR__.'/storage/config.php';
if(!file_exists($configFile)){header('Location: install.php');exit;}
$c=require $configFile;
$db=new PDO("mysql:host={$c['h']};dbname={$c['n']};charset=utf8mb4",$c['u'],$c['p'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function csrf(){if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));return $_SESSION['csrf'];}
function verify_csrf(){if(!hash_equals($_SESSION['csrf']??'',$_POST['csrf']??'')){http_response_code(419);exit('Invalid request token');}}
function flash($s){$_SESSION['flash']=$s;}
function redirect_to($p='dashboard'){header('Location: index.php?p='.$p);exit;}
function logged_in(){return !empty($_SESSION['user_id']);}
function hm_tenant_id(): int {return (int)($_SESSION['tenant_id']??0);}
function hm_assert_tenant_row(string $table,int $id): void {global $db;$allowed=['contacts','brands','campaigns'];if(!in_array($table,$allowed,true)||$id<1)throw new RuntimeException('Invalid related record.');$q=$db->prepare('SELECT id FROM '.$table.' WHERE id=? AND tenant_id=?');$q->execute([$id,hm_tenant_id()]);if(!$q->fetchColumn())throw new RuntimeException('Selected record does not belong to this workspace.');}
function require_login(){
 if(!logged_in()){header('Location: index.php?p=login');exit;}
 global $db;
 if(empty($_SESSION['tenant_id'])){
  $q=$db->prepare("SELECT tu.tenant_id FROM tenant_users tu JOIN tenants t ON t.id=tu.tenant_id WHERE tu.user_id=? AND t.status IN ('trial','active') ORDER BY tu.tenant_id LIMIT 1");
  $q->execute([$_SESSION['user_id']]);$_SESSION['tenant_id']=(int)$q->fetchColumn();
 }
 $q=$db->prepare("SELECT 1 FROM tenant_users tu JOIN tenants t ON t.id=tu.tenant_id WHERE tu.user_id=? AND tu.tenant_id=? AND t.status IN ('trial','active') LIMIT 1");
 $q->execute([$_SESSION['user_id'],hm_tenant_id()]);
 if(!$q->fetchColumn()){unset($_SESSION['tenant_id']);http_response_code(403);exit('No active workspace is assigned to this account. Contact the platform administrator.');}
}
function get_setting($key,$default=''){global $db;$q=$db->prepare('SELECT setting_value FROM settings WHERE setting_key=?');$q->execute([$key]);$v=$q->fetchColumn();return $v===false?$default:$v;}
function set_setting($key,$value){global $db;$q=$db->prepare('INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');$q->execute([$key,$value]);}
function hm_secret_key(): string { $cfg=require __DIR__.'/storage/config.php';return hash('sha256',$cfg['secret'].'|hostmarketer-saas-v1',true); }
function hm_encrypt(string $plain): string {if($plain==='')return '';if(!function_exists('openssl_encrypt'))throw new RuntimeException('OpenSSL extension required.');$iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($plain,'aes-256-gcm',hm_secret_key(),OPENSSL_RAW_DATA,$iv,$tag);if($cipher===false)throw new RuntimeException('Credential encryption failed.');return 'v1:'.base64_encode($iv.$tag.$cipher);}
function hm_decrypt(?string $value): string {if(!$value)return '';if(!str_starts_with($value,'v1:'))throw new RuntimeException('Unknown encrypted credential format.');$raw=base64_decode(substr($value,3),true);if($raw===false||strlen($raw)<29)throw new RuntimeException('Invalid encrypted credential.');$plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',hm_secret_key(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16));if($plain===false)throw new RuntimeException('Unable to decrypt credential; check storage/config.php secret.');return $plain;}
function app_url(){ $https=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off');return ($https?'https':'http').'://'.($_SERVER['HTTP_HOST']??'localhost').rtrim(dirname($_SERVER['SCRIPT_NAME']??'/'),'/');}
function smtp_send($to,$name,$subject,$html){
 global $db;
 $tenant=hm_tenant_id();$settings=null;
 if($tenant){$q=$db->prepare('SELECT * FROM tenant_smtp_settings WHERE tenant_id=?');$q->execute([$tenant]);$settings=$q->fetch();}
 if($settings){$host=$settings['host'];$port=(int)$settings['port'];$user=$settings['username']??'';$pass=hm_decrypt($settings['password_enc']??'');$secure=$settings['encryption'];$from=$settings['from_email'];$fromName=$settings['from_name'];}
 else{if($tenant)throw new Exception('This workspace must configure its own SMTP credentials in SaaS Settings.');$host=get_setting('smtp_host');$port=(int)get_setting('smtp_port','587');$user=get_setting('smtp_user');$pass=get_setting('smtp_pass');$secure=get_setting('smtp_secure','tls');$from=get_setting('smtp_from');$fromName=get_setting('smtp_from_name','Marketing');}
 if(!$host||!$from)throw new Exception('Configure workspace SMTP first.');
 $target=($secure==='ssl'?'ssl://':'').$host.':'.$port;$fp=stream_socket_client($target,$errno,$errstr,20,STREAM_CLIENT_CONNECT);if(!$fp)throw new Exception("SMTP connection failed: $errstr");
 stream_set_timeout($fp,20);
 $read=function()use($fp){$data='';do{$line=fgets($fp,515);if($line===false)throw new Exception('SMTP connection closed');$data.=$line;}while(isset($line[3])&&$line[3]==='-');if(!preg_match('/^[23]/',substr($data,0,1)))throw new Exception('SMTP: '.trim($data));return $data;};
 $cmd=function($s)use($fp,$read){fwrite($fp,$s."\r\n");return $read();};
 try{$read();$cmd('EHLO '.($_SERVER['HTTP_HOST']??'localhost'));if($secure==='tls'){$cmd('STARTTLS');if(!stream_socket_enable_crypto($fp,true,STREAM_CRYPTO_METHOD_TLS_CLIENT))throw new Exception('SMTP STARTTLS failed');$cmd('EHLO '.($_SERVER['HTTP_HOST']??'localhost'));}if($user!==''){$cmd('AUTH LOGIN');$cmd(base64_encode($user));$cmd(base64_encode($pass));}$cmd('MAIL FROM:<'.$from.'>');$cmd('RCPT TO:<'.$to.'>');$cmd('DATA');$base=rtrim(get_setting('site_url',app_url()),'/');$unsub=$base.'/unsubscribe.php?t='.rawurlencode($GLOBALS['active_unsub']??'');$headers="From: ".mb_encode_mimeheader($fromName)." <$from>\r\nMIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nList-Unsubscribe: <$unsub>\r\nList-Unsubscribe-Post: List-Unsubscribe=One-Click\r\n";$body=preg_replace('/(?m)^\./','..',$html);fwrite($fp,$headers."Subject: ".mb_encode_mimeheader($subject)."\r\n\r\n".$body."\r\n.\r\n");$read();$cmd('QUIT');}finally{fclose($fp);}
}
require_once __DIR__.'/platform-security.php';
hm_security_guard();
?>