<?php
declare(strict_types=1);
final class PlatformSecurity {
 public static function clientIp():string{return substr((string)($_SERVER['REMOTE_ADDR']??'unknown'),0,45);}
 public static function rateLimit(PDO $db,string $scope,string $identity,int $limit,int $window):bool{
  $bucket=intdiv(time(),$window)*$window;$hash=hash('sha256',$scope.'|'.$identity);
  $q=$db->prepare('INSERT INTO rate_limits(bucket_key,window_start,hits,expires_at) VALUES(?,?,1,FROM_UNIXTIME(? + ?)) ON DUPLICATE KEY UPDATE hits=hits+1');$q->execute([$hash,$bucket,$bucket,$window]);
  $q=$db->prepare('SELECT hits FROM rate_limits WHERE bucket_key=? AND window_start=?');$q->execute([$hash,$bucket]);return (int)$q->fetchColumn()<=$limit;
 }
 public static function audit(PDO $db,?int $tenantId,?int $userId,string $action,array $meta=[]):void{
  $q=$db->prepare('INSERT INTO audit_logs(tenant_id,user_id,action,metadata_json,ip_address,created_at) VALUES(?,?,?,?,?,NOW())');$q->execute([$tenantId,$userId,$action,json_encode($meta,JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE),self::clientIp()]);
 }
 public static function verifyWebhook(string $secret,string $raw,string $signature,int $timestamp,int $tolerance=300):bool{
  if($secret===''||abs(time()-$timestamp)>$tolerance)return false;$expected=hash_hmac('sha256',$timestamp.'.'.$raw,$secret);return hash_equals($expected,strtolower(trim($signature)));
 }
 public static function totp(string $secret,string $code,?int $time=null,int $window=1):bool{
  $secret=strtoupper(preg_replace('/[^A-Z2-7]/','',$secret)??'');if($secret==='')return false;$alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$bits='';
  foreach(str_split($secret) as $ch){$pos=strpos($alphabet,$ch);if($pos===false)return false;$bits.=str_pad(decbin($pos),5,'0',STR_PAD_LEFT);}
  $key='';foreach(str_split($bits,8) as $byte){if(strlen($byte)===8)$key.=chr(bindec($byte));}
  $code=preg_replace('/\D/','',$code)??'';if(strlen($code)!==6)return false;$counter=intdiv($time??time(),30);
  for($i=-$window;$i<=$window;$i++){$h=hash_hmac('sha1',pack('N2',0,$counter+$i),$key,true);$o=ord($h[19])&15;$n=((ord($h[$o])&127)<<24)|((ord($h[$o+1])&255)<<16)|((ord($h[$o+2])&255)<<8)|(ord($h[$o+3])&255);if(hash_equals(str_pad((string)($n%1000000),6,'0',STR_PAD_LEFT),$code))return true;}return false;
 }
 public static function idempotency(PDO $db,int $tenantId,string $key,string $requestHash):?array{
  $q=$db->prepare('SELECT request_hash,response_json FROM idempotency_keys WHERE tenant_id=? AND idempotency_key=? AND expires_at>NOW()');$q->execute([$tenantId,$key]);$r=$q->fetch();if(!$r)return null;
  if(!hash_equals($r['request_hash'],$requestHash))throw new RuntimeException('Idempotency key reused with different request data.');return json_decode($r['response_json'],true)?:[];
 }
 public static function saveIdempotency(PDO $db,int $tenantId,string $key,string $requestHash,array $response):void{
  $q=$db->prepare('INSERT INTO idempotency_keys(tenant_id,idempotency_key,request_hash,response_json,created_at,expires_at) VALUES(?,?,?,?,NOW(),DATE_ADD(NOW(),INTERVAL 24 HOUR))');$q->execute([$tenantId,$key,$requestHash,json_encode($response,JSON_UNESCAPED_SLASHES)]);
 }
}
