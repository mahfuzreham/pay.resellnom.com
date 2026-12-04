<?php
require __DIR__.'/app.php';
if(PHP_SAPI!=='cli'){http_response_code(403);exit("CLI only\n");}
$arg=$argv[1]??'';$cfg=require __DIR__.'/storage/config.php';
if(!hash_equals($cfg['secret'],str_replace('--token=','',$arg))){fwrite(STDERR,"Invalid worker token\n");exit(1);}
$lock=$db->query("SELECT GET_LOCK('hostmarketer_campaign_worker',1)")->fetchColumn();
if((int)$lock!==1){echo "Worker already running.\n";exit;}
$q=$db->query("SELECT id,channel,tenant_id FROM campaigns WHERE status IN ('queued','sending') ORDER BY id LIMIT 1");$campaign=$q->fetch();
if(!$campaign){$db->query("SELECT RELEASE_LOCK('hostmarketer_campaign_worker')");echo "No queued campaign.\n";exit;}
$campaignId=(int)$campaign['id'];$channel=$campaign['channel']??'email';$tenant=(int)$campaign['tenant_id'];$_SESSION['tenant_id']=$tenant;
$db->prepare("UPDATE campaigns SET status='sending' WHERE id=? AND tenant_id=?")->execute([$campaignId,$tenant]);
$consent=['email'=>'email_consent','sms'=>'sms_consent','whatsapp'=>'whatsapp_consent'][$channel]??'email_consent';
$db->prepare("UPDATE campaign_recipients cr JOIN contacts c ON c.id=cr.contact_id AND c.tenant_id=cr.tenant_id SET cr.status='skipped' WHERE cr.campaign_id=? AND cr.tenant_id=? AND cr.status='pending' AND c.$consent<>'subscribed'")->execute([$campaignId,$tenant]);
$q=$db->prepare("SELECT cr.id recipient_id,c.id contact_id,c.email,c.phone,c.first_name,c.unsubscribe_token,ca.subject,ca.body FROM campaign_recipients cr JOIN contacts c ON c.id=cr.contact_id AND c.tenant_id=cr.tenant_id JOIN campaigns ca ON ca.id=cr.campaign_id AND ca.tenant_id=cr.tenant_id WHERE cr.campaign_id=? AND cr.tenant_id=? AND cr.status='pending' AND c.$consent='subscribed' ORDER BY cr.id LIMIT 50");
$q->execute([$campaignId,$tenant]);$rows=$q->fetchAll();$sent=0;$monthlySent=0;$includedEmails=0;$creditBalance=0;if($channel==='email'){$quota=$db->prepare('SELECT s.billing_mode,p.included_emails,s.current_period_start FROM tenant_subscriptions s JOIN billing_plans p ON p.id=s.plan_id WHERE s.tenant_id=? ORDER BY s.id DESC LIMIT 1');$quota->execute([$tenant]);$plan=$quota->fetch();$periodStart=$plan['current_period_start']??date('Y-m-01 00:00:00');$count=$db->prepare("SELECT COALESCE(SUM(quantity),0) FROM tenant_usage_ledger WHERE tenant_id=? AND event_type='email_sent' AND created_at>=?");$count->execute([$tenant,$periodStart]);$monthlySent=(int)$count->fetchColumn();$includedEmails=($plan&&$plan['billing_mode']!=='credits')?(int)$plan['included_emails']:0;$credits=$db->prepare("SELECT COALESCE(SUM(CASE WHEN event_type='credit_adjustment' THEN quantity WHEN event_type='credit_spent' THEN -quantity ELSE 0 END),0) FROM tenant_usage_ledger WHERE tenant_id=?");$credits->execute([$tenant]);$creditBalance=(int)$credits->fetchColumn();}
function api_send_message($channel,$to,$message){
 global $db,$tenant;
 $q=$db->prepare('SELECT * FROM tenant_channel_settings WHERE tenant_id=? AND channel=? AND enabled=1');$q->execute([$tenant,$channel]);$cfg=$q->fetch();
 if(!$cfg||empty($cfg['api_url']))throw new Exception(strtoupper($channel).' API is not configured/enabled.');
 if(!function_exists('curl_init'))throw new Exception('PHP cURL extension is required.');
 $token=hm_decrypt($cfg['token_enc']??'');
 $payload=json_encode(['to'=>$to,'message'=>$message,'from'=>$cfg['sender']??''],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
 $ch=curl_init($cfg['api_url']);$headers=['Content-Type: application/json','Accept: application/json'];if($token!=='')$headers[]='Authorization: Bearer '.$token;
 curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$payload,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>30,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS]);
 $response=curl_exec($ch);$err=curl_error($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
 if($response===false)throw new Exception('Provider request failed: '.$err);if($code<200||$code>=300)throw new Exception('Provider HTTP '.$code.': '.substr((string)$response,0,500));
}
function add_tracking_links(string $body,array $recipient,int $campaignId,int $tenant): string {
 global $db;
 return preg_replace_callback('/\{\{track:(https:\/\/[^}\s]+)\}\}/i',function($m)use($db,$recipient,$campaignId,$tenant){
  $token=bin2hex(random_bytes(32));$q=$db->prepare('INSERT INTO campaign_tracking_clicks(tenant_id,campaign_id,recipient_id,contact_id,tracking_token,destination_url,clicked_at) VALUES(?,?,?,?,?,?,NOW())');
  $q->execute([$tenant,$campaignId,$recipient['recipient_id'],$recipient['contact_id'],$token,$m[1]]);
  $base=rtrim(get_setting('site_url'),'/');if(!$base)throw new Exception('Set the public HostMarketer URL in SaaS Settings before using tracked links.');return $base.'/track.php?t='.$token;
 },$body);
}
foreach($rows as $r){try{
 $useCredit=false;if($channel==='email'&&$monthlySent>=$includedEmails){if(($plan['billing_mode']??'both')==='monthly')throw new Exception('Monthly email allowance exhausted for this plan.');if($creditBalance<1)throw new Exception('Email allowance exhausted. Add prepaid credits to continue.');$useCredit=true;}
 $message=add_tracking_links($r['body'],$r,$campaignId,$tenant);
 if($channel==='email'){$GLOBALS['active_unsub']=$r['unsubscribe_token'];$base=rtrim(get_setting('site_url'),'/');if(!$base)throw new Exception('Set the public HostMarketer URL in SaaS Settings first.');$url=$base.'/unsubscribe.php?t='.urlencode($r['unsubscribe_token']);$message=str_replace(['{{name}}','{{email}}'],[e($r['first_name']),e($r['email'])],$message).'<hr><p style="font-size:12px">You received this email because you subscribed to updates. <a href="'.e($url).'">Unsubscribe</a>.</p>';smtp_send($r['email'],$r['first_name'],$r['subject'],$message);}
 else{$to=trim($r['phone']);if(!$to)throw new Exception('Contact has no phone number.');$message=str_replace(['{{name}}','{{email}}'],[$r['first_name'],$r['email']],strip_tags($message));api_send_message($channel,$to,$message);}
 $db->prepare("UPDATE campaign_recipients SET status='sent',sent_at=NOW() WHERE id=? AND tenant_id=?")->execute([$r['recipient_id'],$tenant]);
 $usage=$db->prepare("INSERT IGNORE INTO tenant_usage_ledger(tenant_id,event_type,quantity,unit,reference_type,reference_id,idempotency_key) VALUES(?, ?,1,?,?,?,?)");
 $usage->execute([$tenant,$channel==='email'?'email_sent':'message_sent',$channel==='email'?'email':'message','campaign_recipient',$r['recipient_id'],'send-'.$channel.'-'.$r['recipient_id']]);if($channel==='email'){$monthlySent++;if($useCredit){$spend=$db->prepare("INSERT IGNORE INTO tenant_usage_ledger(tenant_id,event_type,quantity,unit,reference_type,reference_id,idempotency_key) VALUES(?,'credit_spent',1,'email_credit','campaign_recipient',?,?)");$spend->execute([$tenant,$r['recipient_id'],'credit-'.$r['recipient_id']]);$creditBalance--;}}$sent++;
 }catch(Throwable $e){$db->prepare("UPDATE campaign_recipients SET status='failed',error=? WHERE id=? AND tenant_id=?")->execute([substr($e->getMessage(),0,1000),$r['recipient_id'],$tenant]);}}
$left=$db->prepare("SELECT COUNT(*) FROM campaign_recipients WHERE campaign_id=? AND tenant_id=? AND status='pending'");$left->execute([$campaignId,$tenant]);if(!(int)$left->fetchColumn())$db->prepare("UPDATE campaigns SET status='completed' WHERE id=? AND tenant_id=?")->execute([$campaignId,$tenant]);
$db->query("SELECT RELEASE_LOCK('hostmarketer_campaign_worker')");
echo "Tenant {$tenant}; channel {$channel}; processed ".count($rows)."; sent {$sent}.\n";
