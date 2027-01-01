<?php
declare(strict_types=1);
session_start();
$required=['curl','json','mbstring','openssl','pdo','pdo_mysql','zip','fileinfo'];
$missing=array_values(array_filter($required,fn($e)=>!extension_loaded($e)));
$lock=__DIR__.'/storage/install.lock';
$done=is_file($lock)||is_file(__DIR__.'/.env');
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$errors=[];$success=false;
if($_SERVER['REQUEST_METHOD']==='POST'&&!$done){
 if($missing)$errors[]='Required PHP extensions are missing: '.implode(', ',$missing);
 $host=trim($_POST['db_host']??'localhost');$name=trim($_POST['db_name']??'');$user=trim($_POST['db_user']??'');$pass=(string)($_POST['db_pass']??'');
 $app=trim($_POST['app_url']??'');$admin=trim(strtolower($_POST['admin_email']??''));$adminName=trim($_POST['admin_name']??'Super Admin');$adminPass=(string)($_POST['admin_password']??'');
 if(!preg_match('/^[a-zA-Z0-9_.-]+$/',$name)||$name==='')$errors[]='Invalid database name.';
 if(!filter_var($app,FILTER_VALIDATE_URL)||!in_array(parse_url($app,PHP_URL_SCHEME),['https','http'],true))$errors[]='Enter a valid APP URL.';
 if(!filter_var($admin,FILTER_VALIDATE_EMAIL))$errors[]='Enter a valid administrator email.';
 if(strlen($adminPass)<12)$errors[]='Administrator password must be at least 12 characters.';
 if(!$errors){
  try{
   $pdo=new PDO('mysql:host='.$host.';dbname='.$name.';charset=utf8mb4',$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
   $sql=file_get_contents(__DIR__.'/database/schema.sql');
   if(!$sql)throw new RuntimeException('database/schema.sql not found.');
   $pdo->exec($sql);
   $q=$pdo->prepare("INSERT INTO users(tenant_id,name,email,password_hash,role,status,created_at) VALUES(NULL,?,?,?,?, 'active',NOW())");
   $q->execute([$adminName,$admin,password_hash($adminPass,PASSWORD_DEFAULT),'super_admin']);
   $key=bin2hex(random_bytes(32));
   $env="APP_ENV=production\nAPP_DEBUG=false\nAPP_URL=".$app."\nAPP_KEY=".$key."\nDB_HOST=".$host."\nDB_NAME=".$name."\nDB_USER=".$user."\nDB_PASS=".$pass."\nGITHUB_REPO=mahfuzreham/pay.resellnom.com\nGITHUB_BRANCH=main\n";
   if(file_put_contents(__DIR__.'/.env',$env,LOCK_EX)===false)throw new RuntimeException('Cannot write .env. Check directory permissions.');
   @chmod(__DIR__.'/.env',0600);if(!is_dir(__DIR__.'/storage'))mkdir(__DIR__.'/storage',0750,true);
   file_put_contents($lock,date(DATE_ATOM)."\n",LOCK_EX);@chmod($lock,0600);
   $success=true;
  }catch(Throwable $e){$errors[]='Installation failed: '.$e->getMessage();}
 }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>PayBridge Installer</title><style>
*{box-sizing:border-box}body{margin:0;background:#071426;color:#eaf3ff;font:15px system-ui;padding:32px 16px}.wrap{max-width:760px;margin:auto}.panel{background:#10243b;border:1px solid #24415f;border-radius:18px;padding:26px;margin:16px 0}h1{font-size:30px;margin:0 0 8px}p,.muted{color:#a9bdd2}.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}label{display:block;color:#c7d8e8;font-size:13px}input{width:100%;margin-top:7px;padding:12px;border:1px solid #36536f;border-radius:9px;background:#071a2d;color:white}button,.btn{display:inline-block;background:#16b9d5;color:#041725;border:0;border-radius:9px;padding:13px 19px;font-weight:700;cursor:pointer;text-decoration:none}.error{background:#51252b;padding:12px;border-radius:8px;color:#ffdadd}.ok{background:#164536;padding:14px;border-radius:8px;color:#d7ffed}.checks{display:flex;flex-wrap:wrap;gap:8px}.tag{padding:7px 10px;border-radius:8px;background:#183752}.bad{background:#51252b}@media(max-width:600px){.grid{grid-template-columns:1fr}.panel{padding:18px}}
</style></head><body><div class="wrap"><section class="panel"><h1>PayBridge Setup Wizard</h1><p>Automatic server checks, database setup and Super Admin provisioning.</p><div class="checks"><?php foreach(['PHP '.PHP_VERSION,'MySQL PDO','cURL','OpenSSL','JSON','ZIP'] as $x):?><span class="tag"><?php echo h($x);?></span><?php endforeach;?></div></section>
<?php if($done):?><section class="panel"><h2>Installation is locked</h2><p>PayBridge already has an .env or installation lock. For security, the installer will not run again.</p><a class="btn" href="/">Open PayBridge</a></section>
<?php elseif($success):?><section class="panel"><div class="ok"><h2>Installation completed</h2><p>Database schema imported and Super Admin created. Installer is now locked.</p></div><a class="btn" href="/?p=login">Sign in</a></section>
<?php else:?>
<section class="panel"><h2>PHP requirements</h2><div class="checks"><?php foreach($required as $ext):?><span class="tag <?php echo extension_loaded($ext)?'':'bad';?>"><?php echo h($ext);?>: <?php echo extension_loaded($ext)?'OK':'MISSING';?></span><?php endforeach;?></div><?php if($missing):?><p class="error">Enable missing extensions in cPanel → Select PHP Version → Extensions, then reload this page.</p><?php endif;?></section>
<?php foreach($errors as $e):?><p class="error"><?php echo h($e);?></p><?php endforeach;?>
<form method="post" class="panel"><h2>Database connection</h2><div class="grid"><label>DB Host<input name="db_host" value="<?php echo h($_POST['db_host']??'localhost');?>" required></label><label>Database name<input name="db_name" value="<?php echo h($_POST['db_name']??'');?>" required></label><label>Database username<input name="db_user" value="<?php echo h($_POST['db_user']??'');?>" required></label><label>Database password<input type="password" name="db_pass" autocomplete="new-password"></label><label>Application URL<input name="app_url" type="url" value="<?php echo h($_POST['app_url']??((!empty($_SERVER['HTTPS'])?'https':'http').'://'.($_SERVER['HTTP_HOST']??'')));?>" required></label></div><h2 style="margin-top:25px">Super Admin account</h2><div class="grid"><label>Admin name<input name="admin_name" value="<?php echo h($_POST['admin_name']??'Super Admin');?>" required></label><label>Admin email<input name="admin_email" type="email" value="<?php echo h($_POST['admin_email']??'');?>" required></label><label style="grid-column:1/-1">Password (minimum 12 characters)<input type="password" name="admin_password" minlength="12" required autocomplete="new-password"></label></div><p class="muted">The installer creates .env, generates APP_KEY, imports the base schema and creates the first Super Admin. It does not overwrite an existing installation.</p><button type="submit" <?php echo $missing?'disabled':'';?>>Install PayBridge</button></form><?php endif;?></div></body></html>