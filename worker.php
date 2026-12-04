<?php
require __DIR__.'/app.php';
if(PHP_SAPI!=='cli'){http_response_code(403);exit("CLI only\n");}
$arg=$argv[1]??'';$cfg=require __DIR__.'/storage/config.php';
if(!hash_equals($cfg['secret'],str_replace('--token=','',$arg))){fwrite(STDERR,"Invalid worker token\n");exit(1);}
$q=$db->query("SELECT id,channel FROM campaigns WHERE status IN ('queued','sending') ORDER BY id LIMIT 1");$campaign=$q->fetch();if(!$campaign){echo "No queued campaign.\n";exit;}
$campaignId=(int)$campaign['id'];$channel=$campaign['channel']??'email';
$db->prepare("UPDATE campaigns SET status='sending' WHERE id=?")->execute([$campaignId]);
$consent=['email'=>'email_consent','sms'=>'sms_consent','whatsapp'=>'whatsapp_consent'][$channel]??'email_consent';
$q=$db->prepare("SELECT cr.id recipient_id,c.id contact_id,c.email,c.phone,c.first_name,c.unsubscribe_token,ca.subject,ca.body FROM campaign_recipients cr JOIN contacts c ON c.id=cr.contact_id JOIN campaigns ca ON ca.id=cr.campaign_id WHERE cr.campaign_id=? AND cr.status='pending' AND c.$consent='subscribed' ORDER BY cr.id LIMIT 50");
$q->execute([$campaignId]);$rows=$q->fetchAll();$sent=0;
function api_send_message($channel,$to,$message){
 global $db;
 $q=$db->prepare('SELECT * FROM channel_settings WHERE channel=? AND enabled=1');$q->execute([$channel]);$cfg=$q->fetch();
 if(!$cfg||empty($cfg['api_url']))throw new Exception(strtoupper($channel).' API is not configured/enabled.');
 if(!function_exists('curl_init'))throw new Exception('PHP cURL extension is required for SMS/WhatsApp API delivery.');
 $payload=json_encode(['to'=>$to,'message'=>$message,'from'=>$cfg['sender']??''],JSON_UNESCAPED_UNICODE);
 $ch=curl_init($cfg['api_url']);$headers=['Content-Type: application/json','Accept: application/json'];
 if(!empty($cfg['api_token']))$headers[]='Authorization: Bearer '.$cfg['api_token'];
 curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$payload,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>30]);
 $response=curl_exec($ch);$err=curl_error($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
 if($response===false)throw new Exception('Provider request failed: '.$err);
 if($code<200||$code>=300)throw new Exception('Provider HTTP '.$code.': '.substr((string)$response,0,500));
}
foreach($rows as $r){try{
 if($channel==='email'){$GLOBALS['active_unsub']=$r['unsubscribe_token'];$base=rtrim(get_setting('site_url',''),'/');if(!$base)throw new Exception('Set Portal base URL in SMTP settings.');$url=$base.'/unsubscribe.php?t='.urlencode($r['unsubscribe_token']);$body=str_replace(['{{name}}','{{email}}'],[e($r['first_name']),e($r['email'])],$r['body']).'<hr><p style="font-size:12px">You received this email because you subscribed to updates. <a href="'.e($url).'">Unsubscribe</a>.</p>';smtp_send($r['email'],$r['first_name'],$r['subject'],$body);}
 else{$to=trim($r['phone']);if(!$to)throw new Exception('Contact has no phone number.');$message=str_replace(['{{name}}','{{email}}'],[$r['first_name'],$r['email']],$r['body']);api_send_message($channel,$to,$message);}
 $db->prepare("UPDATE campaign_recipients SET status='sent',sent_at=NOW() WHERE id=?")->execute([$r['recipient_id']]);$sent++;
 }catch(Throwable $e){$db->prepare("UPDATE campaign_recipients SET status='failed',error=? WHERE id=?")->execute([substr($e->getMessage(),0,1000),$r['recipient_id']]);}}
$left=$db->prepare("SELECT COUNT(*) FROM campaign_recipients WHERE campaign_id=? AND status='pending'");$left->execute([$campaignId]);if(!(int)$left->fetchColumn())$db->prepare("UPDATE campaigns SET status='completed' WHERE id=?")->execute([$campaignId]);
echo "Channel: $channel. Processed ".count($rows)." recipients; sent $sent.\n";
