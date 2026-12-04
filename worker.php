<?php
require __DIR__.'/app.php';
if(PHP_SAPI!=='cli'){http_response_code(403);exit("CLI only\n");}
$arg=$argv[1]??'';$cfg=require __DIR__.'/storage/config.php';
if(!hash_equals($cfg['secret'],str_replace('--token=','',$arg))){fwrite(STDERR,"Invalid worker token\n");exit(1);}
$q=$db->query("SELECT id FROM campaigns WHERE status IN ('queued','sending') ORDER BY id LIMIT 1");$campaignId=$q->fetchColumn();if(!$campaignId){echo "No queued campaign.\n";exit;}
$db->prepare("UPDATE campaigns SET status='sending' WHERE id=?")->execute([$campaignId]);
$q=$db->prepare("SELECT cr.id recipient_id,c.id contact_id,c.email,c.first_name,c.unsubscribe_token,ca.subject,ca.body FROM campaign_recipients cr JOIN contacts c ON c.id=cr.contact_id JOIN campaigns ca ON ca.id=cr.campaign_id WHERE cr.campaign_id=? AND cr.status='pending' AND c.consent='subscribed' ORDER BY cr.id LIMIT 50");
$q->execute([$campaignId]);$rows=$q->fetchAll();$sent=0;
foreach($rows as $r){try{$GLOBALS['active_unsub']=$r['unsubscribe_token'];$base=rtrim(get_setting('site_url',''),'/');if(!$base)throw new Exception('Set the Portal base URL in SMTP settings before running the worker.');$url=$base.'/unsubscribe.php?t='.urlencode($r['unsubscribe_token']);$body=$r['body'].'<hr><p style="font-size:12px">You received this email because you subscribed to updates. <a href="'.e($url).'">Unsubscribe</a>.</p>';smtp_send($r['email'],$r['first_name'],$r['subject'],$body);$db->prepare("UPDATE campaign_recipients SET status='sent',sent_at=NOW() WHERE id=?")->execute([$r['recipient_id']]);$sent++;}catch(Throwable $e){$db->prepare("UPDATE campaign_recipients SET status='failed',error=? WHERE id=?")->execute([substr($e->getMessage(),0,1000),$r['recipient_id']]);}}
$left=$db->prepare("SELECT COUNT(*) FROM campaign_recipients WHERE campaign_id=? AND status='pending'");$left->execute([$campaignId]);if(!(int)$left->fetchColumn())$db->prepare("UPDATE campaigns SET status='completed' WHERE id=?")->execute([$campaignId]);
echo "Processed ".count($rows)." recipients; sent $sent. Run again for next batch.\n";