<?php
require __DIR__.'/app.php';
if(logged_in()){header('Location: index.php');exit;}
$error='';$plans=$db->query('SELECT id,code,name,monthly_price,currency FROM billing_plans WHERE active=1 ORDER BY monthly_price')->fetchAll();
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 try{
  $name=trim($_POST['name']??'');$workspace=trim($_POST['workspace']??'');$email=strtolower(trim($_POST['email']??''));$password=$_POST['password']??'';$planId=(int)($_POST['plan_id']??0);
  if($name===''||$workspace===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<12)throw new RuntimeException('Name, workspace, valid email and password of at least 12 characters are required.');
  $slug=strtolower(trim(preg_replace('/[^a-z0-9]+/i','-',$workspace),'-'));$slug=substr($slug,0,90).'-'.substr(bin2hex(random_bytes(4)),0,8);
  $db->beginTransaction();
  $q=$db->prepare('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)');$q->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT)]);$uid=(int)$db->lastInsertId();
  $q=$db->prepare("INSERT INTO tenants(name,slug,status) VALUES(?,?,'trial')");$q->execute([$workspace,$slug]);$tid=(int)$db->lastInsertId();
  $q=$db->prepare("INSERT INTO tenant_users(tenant_id,user_id,role) VALUES(?,?,'owner')");$q->execute([$tid,$uid]);
  $q=$db->prepare('SELECT id FROM billing_plans WHERE id=? AND active=1 LIMIT 1');$q->execute([$planId]);$plan=(int)$q->fetchColumn();if(!$plan)throw new RuntimeException('Selected plan is unavailable. Run the SaaS database migration first.');
  $q=$db->prepare("INSERT INTO tenant_subscriptions(tenant_id,plan_id,status,billing_mode,trial_ends_at) VALUES(?,?,'trial','both',DATE_ADD(NOW(),INTERVAL 14 DAY))");$q->execute([$tid,$plan]);
  $q=$db->prepare('INSERT INTO brands(name,tenant_id) VALUES(?,?)');$q->execute([$workspace,$tid]);
  $db->commit();session_regenerate_id(true);$_SESSION['user_id']=$uid;$_SESSION['user_name']=$name;$_SESSION['tenant_id']=$tid;header('Location: saas.php');exit;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();$error=$e->getMessage();}
}
?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><link rel="stylesheet" href="assets/style.css"><title>Create HostMarketer Workspace</title></head><body><main class="install"><h1>Create HostMarketer workspace</h1><p>14-day trial. Each workspace has its own contacts, campaigns, connectors and SMTP settings.</p><?php if($error!==''):?><p class="err"><?=e($error)?></p><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><label>Your name<input name="name" required></label><label>Company / workspace name<input name="workspace" required></label><label>Email<input type="email" name="email" required></label><label>Plan<select name="plan_id" required><?php foreach($plans as $pl):?><option value="<?=$pl['id']?>"><?=e($pl['name'])?> — <?=e($pl['currency'])?> <?=e($pl['monthly_price'])?> / month</option><?php endforeach;?></select></label><label>Password (minimum 12 characters)<input type="password" name="password" minlength="12" required></label><button>Create workspace</button></form><p><a href="index.php?p=login">Already have an account? Sign in</a></p></main></body></html>
