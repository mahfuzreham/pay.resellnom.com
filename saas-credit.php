<?php
require __DIR__.'/app.php';
if(PHP_SAPI!=='cli'){http_response_code(403);exit("CLI only\n");}
$opts=[];foreach(array_slice($argv,1) as $arg){if(str_starts_with($arg,'--')&&str_contains($arg,'=')){[$k,$v]=explode('=',substr($arg,2),2);$opts[$k]=$v;}}
$cfg=require __DIR__.'/storage/config.php';if(!hash_equals($cfg['secret'],$opts['token']??'')){fwrite(STDERR,"Invalid token\n");exit(1);}
$tenant=(int)($opts['tenant']??0);$credits=(int)($opts['credits']??0);$reference=trim($opts['reference']??'');
if($tenant<1||$credits<1||$credits>10000000||$reference===''){fwrite(STDERR,"Usage: php saas-credit.php --token=SECRET --tenant=ID --credits=COUNT --reference=VERIFIED_PAYMENT_REFERENCE\n");exit(1);}
$q=$db->prepare('SELECT id FROM tenants WHERE id=? AND status IN (\'trial\',\'active\',\'past_due\')');$q->execute([$tenant]);if(!$q->fetchColumn()){fwrite(STDERR,"Tenant not found or inactive\n");exit(1);}
$key='payment-'.hash('sha256',$tenant.'|'.$reference);
$q=$db->prepare("INSERT IGNORE INTO tenant_usage_ledger(tenant_id,event_type,quantity,unit,reference_type,idempotency_key,meta_json) VALUES(?,'credit_adjustment',?,'email_credit','verified_payment',?,?)");
$q->execute([$tenant,$credits,$key,json_encode(['payment_reference'=>$reference])]);
echo $q->rowCount()?'Credits granted.':'This payment reference was already processed.\n';
