<?php
declare(strict_types=1);
/**
 * GitHub main-branch updater. Invoke only from the authenticated Super Admin route.
 * Requires cURL and ZipArchive. Preserves .env, storage and installer lock.
 */
final class PayBridgeUpdater {
 public static function autoCheck():void {
  if(PHP_SAPI==='cli'||!is_dir(__DIR__.'/../storage'))return;
  $state=__DIR__.'/../storage/update-check.json';$now=time();$saved=is_file($state)?json_decode((string)file_get_contents($state),true):[];
  if(is_array($saved)&&($now-(int)($saved['checked_at']??0))<300)return;
  $repo=$_ENV['GITHUB_REPO']??'mahfuzreham/pay.resellnom.com';$branch=$_ENV['GITHUB_BRANCH']??'main';
  if(!preg_match('~^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$~',$repo)||!preg_match('/^[A-Za-z0-9_.-]+$/',$branch))return;
  $ch=curl_init('https://api.github.com/repos/'.$repo.'/commits/'.rawurlencode($branch));
  curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>8,CURLOPT_USERAGENT=>'PayBridge-AutoUpdater',CURLOPT_HTTPHEADER=>['Accept: application/vnd.github+json'],CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
  $body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
  if($body===false||$status!==200)return;$json=json_decode($body,true);$remote=$json['sha']??'';if(!is_string($remote)||!preg_match('/^[a-f0-9]{40}$/',$remote))return;
  $local=(string)($saved['commit']??'');
  if($local===''){file_put_contents($state,json_encode(['checked_at'=>$now,'commit'=>$remote]),LOCK_EX);return;}
  if(hash_equals($local,$remote)){file_put_contents($state,json_encode(['checked_at'=>$now,'commit'=>$remote]),LOCK_EX);return;}
  try{self::update();file_put_contents($state,json_encode(['checked_at'=>time(),'commit'=>$remote]),LOCK_EX);}
  catch(Throwable $e){file_put_contents($state,json_encode(['checked_at'=>$now-240,'commit'=>$local]),LOCK_EX);error_log('PayBridge auto-update failed: '.$e->getMessage());}
 }
 public static function update():array {
  if(!extension_loaded('curl')||!class_exists('ZipArchive'))throw new RuntimeException('PHP cURL and ZIP extensions are required for automatic updates.');
  $repo=$_ENV['GITHUB_REPO']??'mahfuzreham/pay.resellnom.com';$branch=$_ENV['GITHUB_BRANCH']??'main';
  if(!preg_match('~^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$~',$repo)||!preg_match('/^[A-Za-z0-9_.-]+$/',$branch))throw new RuntimeException('Invalid GitHub repository configuration.');
  $url='https://codeload.github.com/'.$repo.'/zip/refs/heads/'.$branch;
  $tmp=tempnam(sys_get_temp_dir(),'pb-update-');$ch=curl_init($url);
  curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>true,CURLOPT_MAXREDIRS=>3,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>120,CURLOPT_USERAGENT=>'PayBridge-Updater',CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
  $data=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);curl_close($ch);
  if($data===false||$status!==200){@unlink($tmp);throw new RuntimeException('GitHub download failed (HTTP '.$status.'): '.$err);}
  if(file_put_contents($tmp,$data,LOCK_EX)===false){@unlink($tmp);throw new RuntimeException('Cannot write update archive.');}
  $zip=new ZipArchive();if($zip->open($tmp)!==true){@unlink($tmp);throw new RuntimeException('Downloaded GitHub archive is invalid.');}
  $root='';for($i=0;$i<$zip->numFiles;$i++){$n=$zip->getNameIndex($i);if($n&&str_contains($n,'/')){$root=explode('/',$n,2)[0].'/';break;}}
  if($root===''){$zip->close();@unlink($tmp);throw new RuntimeException('Unexpected archive layout.');}
  $updated=[];$preserve=['.env','installer.php','storage/','vendor/'];
  for($i=0;$i<$zip->numFiles;$i++){
   $entry=$zip->getNameIndex($i);if(!$entry||!str_starts_with($entry,$root))continue;$rel=substr($entry,strlen($root));if($rel===''||str_ends_with($rel,'/'))continue;
   if(str_contains($rel,'..')||str_starts_with($rel,'.git/'))continue;$skip=false;foreach($preserve as $p){if($rel===$p||str_starts_with($rel,$p)){$skip=true;break;}}if($skip)continue;
   $contents=$zip->getFromIndex($i);if($contents===false)continue;$dest=__DIR__.'/'.$rel;$dir=dirname($dest);if(!is_dir($dir)&&!mkdir($dir,0755,true)&&!is_dir($dir))throw new RuntimeException('Cannot create directory '.$dir);
   $stage=$dest.'.pbtmp';if(file_put_contents($stage,$contents,LOCK_EX)===false)throw new RuntimeException('Cannot write '.$rel);if(!rename($stage,$dest))throw new RuntimeException('Cannot replace '.$rel);$updated[]=$rel;
  }
  $zip->close();@unlink($tmp);file_put_contents(__DIR__.'/storage/last-update.json',json_encode(['branch'=>$branch,'updated_at'=>date(DATE_ATOM),'files'=>$updated],JSON_PRETTY_PRINT));return $updated;
 }
}
