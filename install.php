<?php
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{$h=$_POST['host']??'localhost';$n=$_POST['name']??'';$u=$_POST['user']??'';$p=$_POST['pass']??'';
 $db=new PDO("mysql:host=$h;dbname=$n;charset=utf8mb4",$u,$p,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $sql=file_get_contents(__DIR__.'/database/schema.sql');foreach(array_filter(array_map('trim',explode(';',$sql))) as $q)$db->exec($q);
 file_put_contents(__DIR__.'/storage/config.php',"<?php return ".var_export(compact('h','n','u','p'),true).";");chmod(__DIR__.'/storage/config.php',0600);header('Location: index.php');exit;
 }catch(Throwable $e){$error=$e->getMessage();}
}
?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><link rel="stylesheet" href="assets/style.css"><title>Install Portal</title></head><body><main class="install"><h1>Central Marketing Portal</h1><p>Enter cPanel MySQL database credentials.</p><p class="err"><?=htmlspecialchars($error)?></p><form method="post"><label>Database host<input name="host" value="localhost"></label><label>Database name<input name="name" required></label><label>Database user<input name="user" required></label><label>Password<input type="password" name="pass"></label><button>Install</button></form></main></body></html>