<?php
require __DIR__.'/app.php';
if(PHP_SAPI!=='cli'){http_response_code(403);exit("CLI only\n");}
$arg=$argv[1]??'';$cfg=require __DIR__.'/storage/config.php';
if(!hash_equals($cfg['secret'],str_replace('--token=','',$arg))){fwrite(STDERR,"Invalid sync token\n");exit(1);}
function hm_api_call(array $c,array $auth,string $action,array $params=[]): array {
 if(!function_exists('curl_init'))throw new RuntimeException('cURL is required for WHMCS API sync.');
 $url=$c['base_url'];if(strtolower((string)parse_url($url,PHP_URL_SCHEME))!=='https')throw new RuntimeException('WHMCS API connector requires HTTPS.');
 $post=array_merge(['identifier'=>$auth['secret']??'','secret'=>$auth['extra']??'','action'=>$action,'responsetype'=>'json'],$params);
 $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post),CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>60,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS]);
 $raw=curl_exec($ch);$err=curl_error($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
 if($raw===false)throw new RuntimeException('WHMCS API request failed: '.$err);if($code<200||$code>=300)throw new RuntimeException('WHMCS API HTTP '.$code);
 $data=json_decode($raw,true);if(!is_array($data)||strtolower($data['result']??'')!=='success')throw new RuntimeException('WHMCS API error: '.substr((string)($data['message']??$raw),0,500));return $data;
}
function hm_client(PDO $db,int $tenant,int $connector,array $r): ?int {
 $email=strtolower(trim((string)($r['email']??'')));if(!filter_var($email,FILTER_VALIDATE_EMAIL))return null;
 $q=$db->prepare('SELECT id FROM contacts WHERE tenant_id=? AND email=?');$q->execute([$tenant,$email]);$id=$q->fetchColumn();
 if($id){$q=$db->prepare("UPDATE contacts SET first_name=IF(?='',first_name,?),last_name=IF(?='',last_name,?),company=IF(?='',company,?),phone=IF(?='',phone,?) WHERE id=? AND tenant_id=?");$first=trim((string)($r['firstname']??$r['first_name']??''));$last=trim((string)($r['lastname']??$r['last_name']??''));$company=trim((string)($r['companyname']??$r['company']??''));$phone=trim((string)($r['phonenumber']??$r['phone']??''));$q->execute([$first,$first,$last,$last,$company,$company,$phone,$phone,$id,$tenant]);return (int)$id;}
 $cfg=require __DIR__.'/storage/config.php';$token=hash_hmac('sha256',$tenant.'|'.$email,$cfg['secret']);
 $q=$db->prepare("INSERT INTO contacts(email,first_name,last_name,company,phone,country,unsubscribe_token,tenant_id) VALUES(?,?,?,?,?,?,?,?)");
 $q->execute([$email,trim((string)($r['firstname']??$r['first_name']??'')),trim((string)($r['lastname']??$r['last_name']??'')),trim((string)($r['companyname']??$r['company']??'')),trim((string)($r['phonenumber']??$r['phone']??'')),trim((string)($r['country']??'')),$token,$tenant]);return (int)$db->lastInsertId();
}
function hm_external(PDO $db,int $tenant,int $connector,string $type,string $externalId,?int $contactId,?string $email,array $payload): bool {
 $allow=['client'=>['id','email','firstname','lastname','companyname','phonenumber','country'],'service'=>['id','hostingid','userid','packageid','domain','username','domainstatus','status','nextduedate','amount','currency','billingcycle'],'order'=>['id','orderid','userid','email','date','datecreated','status','amount','total','currency']];
 if(isset($allow[$type]))$payload=array_intersect_key($payload,array_flip($allow[$type]));
 $q=$db->prepare('INSERT INTO external_records(tenant_id,connector_id,record_type,external_id,contact_id,email,payload_json,synced_at) VALUES(?,?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE contact_id=VALUES(contact_id),email=VALUES(email),payload_json=VALUES(payload_json),synced_at=NOW()');
 $q->execute([$tenant,$connector,$type,$externalId,$contactId,$email,json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)]);return $q->rowCount()>0;
}
function hm_order(PDO $db,int $tenant,int $connector,array $o,?int $contactId): void {
 $oid=(string)($o['id']??$o['orderid']??'');if($oid==='')return;$email=strtolower(trim((string)($o['email']??'')));
 $amount=is_numeric($o['amount']??$o['total']??null)?(float)($o['amount']??$o['total']):null;
 $currency=substr((string)($o['currency']??''),0,3)?:null;
 $orderedRaw=$o['date']??$o['datecreated']??null;$orderedAt=$orderedRaw&&strtotime((string)$orderedRaw)?date('Y-m-d H:i:s',strtotime((string)$orderedRaw)):date('Y-m-d H:i:s');$campaign=null;if($contactId){$q=$db->prepare("SELECT campaign_id FROM campaign_recipients WHERE tenant_id=? AND contact_id=? AND status='sent' AND sent_at<=? AND sent_at>=DATE_SUB(?,INTERVAL 30 DAY) ORDER BY sent_at DESC LIMIT 1");$q->execute([$tenant,$contactId,$orderedAt,$orderedAt]);$campaign=$q->fetchColumn()?:null;}
 $q=$db->prepare("INSERT INTO purchase_events(tenant_id,connector_id,campaign_id,contact_id,external_order_id,customer_email,amount,currency,event_status,attribution_method,ordered_at) VALUES(?,?,?,?,?,?,?,?, 'matched','email_time_match',?) ON DUPLICATE KEY UPDATE contact_id=VALUES(contact_id),customer_email=VALUES(customer_email),amount=VALUES(amount),currency=VALUES(currency),ordered_at=VALUES(ordered_at)");
 $q->execute([$tenant,$connector,$campaign,$contactId,$oid,$email?:null,$amount,$currency,$orderedAt]);
}
function hm_sync_connector(PDO $db,array $c): array {
 $tenant=(int)$c['tenant_id'];$id=(int)$c['id'];$auth=json_decode(hm_decrypt($c['credentials_enc']??''),true,512,JSON_THROW_ON_ERROR);
 $q=$db->prepare("INSERT INTO connector_sync_runs(tenant_id,connector_id,status,started_at) VALUES(?,?,'running',NOW())");$q->execute([$tenant,$id]);$run=(int)$db->lastInsertId();
 $stats=['clients_seen'=>0,'clients_created'=>0,'clients_updated'=>0,'services_seen'=>0,'orders_seen'=>0];
 try{
  $clients=[];$orders=[];$services=[];
  if($c['connector_type']==='whmcs_mysql'){
   $dsn='mysql:host='.$c['host'].';dbname='.$c['database_name'].';charset=utf8mb4';$remote=new PDO($dsn,$c['username'],(string)($auth['secret']??''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_TIMEOUT=>15]);
   $clients=$remote->query("SELECT id,email,firstname,lastname,companyname,phonenumber,country FROM tblclients WHERE email<>'' ORDER BY id LIMIT 10000")->fetchAll();
   $services=$remote->query("SELECT h.id,h.userid,h.packageid,h.domain,h.username,h.domainstatus,h.nextduedate,h.amount,h.billingcycle,c.email,cur.code currency FROM tblhosting h LEFT JOIN tblclients c ON c.id=h.userid LEFT JOIN tblcurrencies cur ON cur.id=c.currency ORDER BY h.id LIMIT 20000")->fetchAll();
   $orders=$remote->query("SELECT o.id,o.userid,o.date,o.status,o.amount,c.email,cur.code currency FROM tblorders o LEFT JOIN tblclients c ON c.id=o.userid LEFT JOIN tblcurrencies cur ON cur.id=c.currency ORDER BY o.id LIMIT 20000")->fetchAll();
  }elseif($c['connector_type']==='whmcs_api'){
   $start=0;do{$data=hm_api_call($c,$auth,'GetClients',['limitstart'=>$start,'limitnum'=>250]);$batch=$data['clients']['client']??[];if(isset($batch['id']))$batch=[$batch];$clients=array_merge($clients,$batch);$total=(int)($data['totalresults']??count($clients));$start+=250;}while(count($batch)===250&&$start<$total&&$start<10000);
   $od=hm_api_call($c,$auth,'GetOrders',['limitstart'=>0,'limitnum'=>500]);$orders=$od['orders']['order']??[];if(isset($orders['id']))$orders=[$orders];
   // Bulk hosting service sync is handled by the read-only MySQL connector to avoid one API request per client.\n  }else throw new RuntimeException('Unsupported connector.');
  $stats['clients_seen']=count($clients);
  foreach($clients as $cl){$cid=(string)($cl['id']??$cl['userid']??'');if($cid==='')continue;$email=strtolower(trim((string)($cl['email']??'')));$q=$db->prepare('SELECT id FROM contacts WHERE tenant_id=? AND email=?');$q->execute([$tenant,$email]);$exists=(bool)$q->fetchColumn();$contact=hm_client($db,$tenant,$id,$cl);if(!$contact)continue;if($exists)$stats['clients_updated']++;else $stats['clients_created']++;hm_external($db,$tenant,$id,'client',$cid,$contact,$email,$cl);}
  foreach($services as $s){$sid=(string)($s['id']??$s['hostingid']??'');if($sid==='')continue;$email=strtolower(trim((string)($s['email']??'')));$q=$db->prepare('SELECT id FROM contacts WHERE tenant_id=? AND email=?');$q->execute([$tenant,$email]);$contact=$q->fetchColumn();if(!$contact)continue;$stats['services_seen']++;hm_external($db,$tenant,$id,'service',$sid,(int)$contact,$email,$s);$type='Shared Hosting';$domain=(string)($s['domain']??$s['username']??'');$status=strtolower((string)($s['domainstatus']??$s['status']??'active'));$due=$s['nextduedate']??null;$amount=is_numeric($s['amount']??null)?$s['amount']:null;$db->prepare('INSERT INTO hosting_services(contact_id,service_type,domain,status,next_due,amount,currency,tenant_id,connector_id,external_id) VALUES(?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE contact_id=VALUES(contact_id),service_type=VALUES(service_type),domain=VALUES(domain),status=VALUES(status),next_due=VALUES(next_due),amount=VALUES(amount),currency=VALUES(currency)')->execute([(int)$contact,$type,$domain,$status,($due&&strtotime((string)$due))?date('Y-m-d',strtotime((string)$due)):null,$amount,substr((string)($s['currency']??'USD'),0,8),$tenant,$id,$sid]);}
  foreach($orders as $o){$oid=(string)($o['id']??$o['orderid']??'');if($oid==='')continue;$email=strtolower(trim((string)($o['email']??'')));if($email===''&&!empty($o['userid'])){$q=$db->prepare("SELECT email FROM external_records WHERE tenant_id=? AND connector_id=? AND record_type='client' AND external_id=?");$q->execute([$tenant,$id,(string)$o['userid']]);$email=strtolower((string)$q->fetchColumn());}$q=$db->prepare('SELECT id FROM contacts WHERE tenant_id=? AND email=?');$q->execute([$tenant,$email]);$contact=$q->fetchColumn();hm_external($db,$tenant,$id,'order',$oid,$contact?(int)$contact:null,$email,$o);$o['email']=$email;hm_order($db,$tenant,$id,$o,$contact?(int)$contact:null);$stats['orders_seen']++;}
  $db->prepare("UPDATE tenant_connectors SET last_sync_at=NOW(),next_sync_at=DATE_ADD(NOW(),INTERVAL 10 DAY),status='active' WHERE id=? AND tenant_id=?")->execute([$id,$tenant]);
  $db->prepare("UPDATE connector_sync_runs SET status='completed',finished_at=NOW(),clients_seen=?,clients_created=?,clients_updated=?,services_seen=?,orders_seen=? WHERE id=?")->execute([$stats['clients_seen'],$stats['clients_created'],$stats['clients_updated'],$stats['services_seen'],$stats['orders_seen'],$run]);
 }catch(Throwable $e){$db->prepare("UPDATE tenant_connectors SET status='error',next_sync_at=DATE_ADD(NOW(),INTERVAL 1 DAY) WHERE id=? AND tenant_id=?")->execute([$id,$tenant]);$db->prepare("UPDATE connector_sync_runs SET status='failed',finished_at=NOW(),error_summary=? WHERE id=?")->execute([substr($e->getMessage(),0,1500),$run]);fwrite(STDERR,"Connector {$id}: ".$e->getMessage()."\n");}
 return $stats;
}
$lock=$db->query("SELECT GET_LOCK('hostmarketer_saas_sync',1)")->fetchColumn();
if((int)$lock!==1){echo "Sync job already running.\n";exit;}
try {
 $q=$db->query("SELECT * FROM tenant_connectors WHERE sync_enabled=1 AND status IN ('active','error') AND (next_sync_at IS NULL OR next_sync_at<=NOW()) ORDER BY next_sync_at LIMIT 20");
 $connectors=$q->fetchAll();
 if(!$connectors){echo "No connectors due for sync.\n";exit;}
 foreach($connectors as $connector){$stats=hm_sync_connector($db,$connector);echo "Connector {$connector['id']}: ".json_encode($stats)."\n";}
} finally {
 $db->query("SELECT RELEASE_LOCK('hostmarketer_saas_sync')");
}
