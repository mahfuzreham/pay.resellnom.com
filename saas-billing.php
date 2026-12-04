<?php
require __DIR__.'/app.php';
if(PHP_SAPI!=='cli'){http_response_code(403);exit("CLI only\n");}
$arg=$argv[1]??'';$cfg=require __DIR__.'/storage/config.php';if(!hash_equals($cfg['secret'],str_replace('--token=','',$arg))){fwrite(STDERR,"Invalid billing token\n");exit(1);}
$lock=$db->query("SELECT GET_LOCK('hostmarketer_saas_billing',1)")->fetchColumn();if((int)$lock!==1){echo "Billing job already running.\n";exit;}
try{
 $q=$db->query("SELECT s.*,p.monthly_price,p.currency,p.name plan_name FROM tenant_subscriptions s JOIN billing_plans p ON p.id=s.plan_id JOIN tenants t ON t.id=s.tenant_id WHERE s.status IN ('trial','active','past_due') AND s.billing_mode IN ('monthly','both') AND p.monthly_price>0 AND ((s.current_period_end IS NOT NULL AND s.current_period_end<=NOW()) OR (s.current_period_end IS NULL AND s.trial_ends_at IS NOT NULL AND s.trial_ends_at<=NOW())) ORDER BY s.tenant_id LIMIT 500");
 $rows=$q->fetchAll();$made=0;
 foreach($rows as $s){$tenant=(int)$s['tenant_id'];$unpaid=$db->prepare("SELECT COUNT(*) FROM billing_invoices WHERE tenant_id=? AND status='unpaid'");$unpaid->execute([$tenant]);if((int)$unpaid->fetchColumn()>0)continue;$period=$s['current_period_end']?:$s['trial_ends_at'];$periodKey=date('Ym',strtotime($period));$number='HM-'.$tenant.'-'.$periodKey;
  $check=$db->prepare('SELECT id FROM billing_invoices WHERE tenant_id=? AND invoice_number=?');$check->execute([$tenant,$number]);if($check->fetchColumn())continue;
  $db->beginTransaction();
  try{$db->prepare("INSERT INTO billing_invoices(tenant_id,subscription_id,invoice_number,amount,currency,status,due_at) VALUES(?,?,?,?,?,'unpaid',DATE_ADD(NOW(),INTERVAL 7 DAY))")->execute([$tenant,$s['id'],$number,$s['monthly_price'],$s['currency']]);
   $db->prepare("UPDATE tenant_subscriptions SET status='past_due',current_period_start=NOW(),current_period_end=DATE_ADD(NOW(),INTERVAL 1 MONTH) WHERE id=?")->execute([$s['id']]);
   $db->commit();$made++;
  }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 echo "Monthly invoices created: {$made}\n";
}finally{$db->query("SELECT RELEASE_LOCK('hostmarketer_saas_billing')");}
