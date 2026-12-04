<?php
$error='';
if(file_exists(__DIR__.'/storage/config.php')){http_response_code(403);exit('Already installed. Remove install.php.');}
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  $h=trim($_POST['host']??'localhost');$n=trim($_POST['name']??'');$u=trim($_POST['user']??'');$p=$_POST['pass']??'';
  $email=filter_var($_POST['admin_email']??'',FILTER_VALIDATE_EMAIL);$name=trim($_POST['admin_name']??'Admin');$password=$_POST['admin_password']??'';
  if(!$email||strlen($password)<12)throw new Exception('Valid admin email and a password of at least 12 characters are required.');
  $db=new PDO("mysql:host=$h;dbname=$n;charset=utf8mb4",$u,$p,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
  $schema=file_get_contents(__DIR__.'/database/schema.sql');foreach(array_filter(array_map('trim',explode(';',$schema))) as $q)$db->exec($q);
  $q=$db->prepare('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)');$q->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT)]);
  if(!is_dir(__DIR__.'/storage'))mkdir(__DIR__.'/storage',0750,true);
  file_put_contents(__DIR__.'/storage/config.php',"<?php return ".var_export(['h'=>$h,'n'=>$n,'u'=>$u,'p'=>$p,'secret'=>bin2hex(random_bytes(32))],true).";");chmod(__DIR__.'/storage/config.php',0600);
  header('Location: index.php?p=login');exit;
 }catch(Throwable $e){$error=$e->getMessage();}
}
?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><link rel="stylesheet" href="assets/style.css"><title>Install Marketing Portal</title></head><body><main class="install"><h1>Central Marketing Portal</h1><p>Set database and first administrator.</p><p class="err"><?=htmlspecialchars($error)?></p><form method="post"><label>Database host<input name="host" value="localhost" required></label><label>Database name<input name="name" required></label><label>Database user<input name="user" required></label><label>Database password<input type="password" name="pass"></label><hr><label>Admin name<input name="admin_name" value="Administrator" required></label><label>Admin email<input type="email" name="admin_email" required></label><label>Admin password (12+ characters)<input type="password" name="admin_password" minlength="12" required></label><button>Install</button></form></main></body></html>