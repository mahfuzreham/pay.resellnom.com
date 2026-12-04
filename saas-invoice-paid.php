<?php
require __DIR__.'/app.php';
if(PHP_SAPI!=='cli'){http_response_code(403);exit("CLI only\n");}
$opts=[];foreach(array_slice($argv,1) as $arg){if(str_starts_with($arg,'--')&&str_contains($arg,'=')){[$k,$v]=explode('=',substr($arg,2),2);$opts[$k]=$v;}}
$cfg=require __DIR__.'/storage/config.php';if(!hash_equals($cfg['secret'],$opts['token']??'')){fwrite(STDERR,"Invalid token\n");exit(1);}
$tenant=(int)($opts['tenant']??0);$invoice=trim($opts['invoice']??'');$reference=trim($opts['reference']??'');
if($tenant<1||$invoice===''||$reference===''){fwrite(STDERR,"Usage: php saas-invoice-paid.php --token=SECRET --tenant=ID --invoice=INVOICE_NUMBER --reference=VERIFIED_PAYMENT_REFERENCE\n");exit(1);}
$db->beginTransaction();try{
 $q=$db->prepare("SELECT id,subscription_id FROM billing_invoices WHERE tenant_id=? AND invoice_number=? AND status='unpaid' FOR UPDATE");$q->execute([$tenant,$invoice]);$row=$q->fetch();if(!$row)throw new RuntimeException('Unpaid invoice not found.');
 $db->prepare("UPDATE billing_invoices SET status='paid',paid_at=NOW(),payment_reference=? WHERE id=? AND tenant_id=?")->execute([$reference,$row['id'],$tenant]);
 if($row['subscription_id'])$db->prepare("UPDATE tenant_subscriptions SET status='active' WHERE id=? AND tenant_id=?")->execute([$row['subscription_id'],$tenant]);
 $db->commit();echo "Invoice marked paid after supplied verification.\n";
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();fwrite(STDERR,$e->getMessage()."\n");exit(1);}
