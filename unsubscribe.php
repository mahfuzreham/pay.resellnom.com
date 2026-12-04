<?php
require __DIR__.'/app.php';
$token=$_GET['t']??$_POST['t']??'';
if($token===''){http_response_code(400);exit('Invalid unsubscribe link.');}
$q=$db->prepare("SELECT id,email,tenant_id FROM contacts WHERE unsubscribe_token=?");$q->execute([$token]);$c=$q->fetch();
if(!$c){http_response_code(404);exit('Unsubscribe link not found.');}
if($_SERVER['REQUEST_METHOD']==='POST'||isset($_GET['confirm'])){$db->prepare("UPDATE contacts SET consent='unsubscribed',email_consent='unsubscribed' WHERE id=? AND tenant_id=?")->execute([$c['id'],$c['tenant_id']]);?><!doctype html><meta charset="utf-8"><title>Unsubscribed</title><h1>You have been unsubscribed</h1><p><?=htmlspecialchars($c['email'])?> will no longer receive campaigns from this portal.</p><?php exit;}
?><!doctype html><meta charset="utf-8"><title>Unsubscribe</title><h1>Unsubscribe from marketing emails</h1><p>Confirm that you no longer want to receive marketing email at <?=htmlspecialchars($c['email'])?>.</p><form method="post"><input type="hidden" name="t" value="<?=htmlspecialchars($token)?>"><button>Confirm unsubscribe</button></form>