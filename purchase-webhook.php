<?php
require __DIR__.'/app.php';
header('Content-Type: application/json; charset=utf-8');
function hm_json_error(int $code,string $message): void {http_response_code($code);echo json_encode(['ok'=>false,'error'=>$message]);exit;}
if($_SERVER['REQUEST_METHOD']!=='POST')hm_json_error(405,'POST required');
$auth=$_SERVER['HTTP_AUTHORIZATION']??'';if(!preg_match('/^Bearer\s+([a-f0-9]{64})$/i',$auth,$m))hm_json_error(401,'Bearer key required');
$keyHash=hash('sha256',strtolower($m[1]));
$q=$db->prepare('SELECT id,tenant_id,connector_id FROM tenant_webhook_keys WHERE key_hash=? AND active=1 LIMIT 1');$q->execute([$keyHash]);$key=$q->fetch();if(!$key)hm_json_error(403,'Invalid webhook key');
$raw=file_get_contents('php://input');$data=json_decode($raw,true);if(!is_array($data))hm_json_error(400,'Invalid JSON');
$order=trim((string)($data['external_order_id']??''));$email=strtolower(trim((string)($data['email']??'')));if($order===''||strlen($order)>190)hm_json_error(422,'external_order_id is required');
if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))hm_json_error(422,'Invalid email');
$tenant=(int)$key['tenant_id'];$connector=$key['connector_id']?(int)$key['connector_id']:null;
$contact=null;if($email!==''){$q=$db->prepare('SELECT id FROM contacts WHERE tenant_id=? AND email=?');$q->execute([$tenant,$email]);$contact=$q->fetchColumn()?:null;}
$ordered=isset($data['ordered_at'])&&strtotime((string)$data['ordered_at'])?date('Y-m-d H:i:s',strtotime((string)$data['ordered_at'])):date('Y-m-d H:i:s');
$token=trim((string)($data['tracking_token']??''));$click=null;$campaign=null;$method='email_time_match';$status='matched';
if($token!==''&&preg_match('/^[a-f0-9]{64}$/',$token)){
 $q=$db->prepare('SELECT id,campaign_id,contact_id FROM campaign_tracking_clicks WHERE tenant_id=? AND tracking_token=?');$q->execute([$tenant,$token]);$click=$q->fetch();
 if($click){$campaign=(int)$click['campaign_id'];$contact=$contact?:$click['contact_id'];$method='tracking_click';$status='attributed';}
}
if(!$click&&!empty($data['campaign_id'])){$cid=(int)$data['campaign_id'];$q=$db->prepare("SELECT id FROM campaigns WHERE id=? AND tenant_id=?");$q->execute([$cid,$tenant]);if($q->fetchColumn()){$campaign=$cid;$method='order_metadata';$status='attributed';}}
if(!$campaign&&$contact){$q=$db->prepare("SELECT campaign_id FROM campaign_recipients WHERE tenant_id=? AND contact_id=? AND status='sent' AND sent_at<=? AND sent_at>=DATE_SUB(?,INTERVAL 30 DAY) ORDER BY sent_at DESC LIMIT 1");$q->execute([$tenant,$contact,$ordered,$ordered]);$campaign=$q->fetchColumn()?:null;}
$amount=is_numeric($data['amount']??null)?(float)$data['amount']:null;$currency=strtoupper(substr(trim((string)($data['currency']??'')),0,3))?:null;
try{
 $db->beginTransaction();
 $q=$db->prepare("INSERT INTO purchase_events(tenant_id,connector_id,campaign_id,contact_id,external_order_id,customer_email,amount,currency,event_status,attribution_method,click_id,ordered_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE campaign_id=VALUES(campaign_id),contact_id=VALUES(contact_id),customer_email=VALUES(customer_email),amount=VALUES(amount),currency=VALUES(currency),event_status=VALUES(event_status),attribution_method=VALUES(attribution_method),click_id=VALUES(click_id),ordered_at=VALUES(ordered_at)");
 $q->execute([$tenant,$connector,$campaign,$contact,$order,$email?:null,$amount,$currency,$status,$method,$click['id']??null,$ordered]);
 $db->prepare('UPDATE tenant_webhook_keys SET last_used_at=NOW() WHERE id=?')->execute([$key['id']]);
 $db->commit();
 echo json_encode(['ok'=>true,'event_status'=>$status,'attribution_method'=>$method]);
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();hm_json_error(500,'Could not record purchase event');}
