<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/PlatformSecurity.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit;}
$raw=file_get_contents('php://input')?:'';$tenant=(int)($_GET['tenant']??0);$timestamp=(int)($_SERVER['HTTP_X_PB_TIMESTAMP']??0);$signature=(string)($_SERVER['HTTP_X_PB_SIGNATURE']??'');
if($tenant<1||strlen($raw)>262144){http_response_code(400);exit;}
$q=db()->prepare('SELECT webhook_secret_enc FROM webhook_endpoints WHERE tenant_id=? AND enabled=1 LIMIT 1');$q->execute([$tenant]);$enc=$q->fetchColumn();if(!$enc){http_response_code(404);exit;}
try{$secret=decrypt_secret((string)$enc);}catch(Throwable $e){http_response_code(500);exit;}
if(!PlatformSecurity::verifyWebhook($secret,$raw,$signature,$timestamp)){http_response_code(401);exit;}
$event=json_decode($raw,true);if(!is_array($event)||empty($event['event_id'])){http_response_code(422);exit;}
try{$q=db()->prepare('INSERT INTO inbound_webhook_events(tenant_id,event_id,payload_json,received_at) VALUES(?,?,?,NOW())');$q->execute([$tenant,$event['event_id'],$raw]);}
catch(PDOException $e){if((string)$e->getCode()==='23000'){http_response_code(200);exit('duplicate');}throw $e;}
http_response_code(202);echo 'accepted';
