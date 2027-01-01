<?php
require dirname(__DIR__).'/app/bootstrap.php';
$paymentId=trim($_GET['paymentID']??$_GET['paymentId']??'');$status=strtolower(trim($_GET['status']??''));if(!$paymentId){http_response_code(400);exit('Missing payment ID');}
$q=db()->prepare('SELECT p.id,p.status,p.gateway_id,g.credentials_enc,g.mode,a.gateway_payment_id FROM payment_attempts a JOIN payments p ON p.id=a.payment_id JOIN gateways g ON g.id=p.gateway_id WHERE a.gateway_payment_id=? LIMIT 1');$q->execute([$paymentId]);$row=$q->fetch();if(!$row){http_response_code(404);exit('Unknown payment');}
if($row['status']==='paid'){header('Location: '.rtrim($_ENV['APP_URL'],'/').'/?p=payment-result&status=success');exit;}
try{$c=json_decode(decrypt_secret($row['credentials_enc']),true);$gateway=new BkashTokenized($c,$row['mode']);$result=$status==='success'?$gateway->execute($paymentId):$gateway->query($paymentId);$trx=$result['trxID']??$result['trxId']??null;$state=strtolower($result['transactionStatus']??$result['status']??'');$ok=($state==='completed'||$state==='success'||$state==='successful')&&$trx;
if($ok){$q=db()->prepare("UPDATE payments SET status='paid',gateway_reference=?,updated_at=NOW() WHERE id=? AND status='pending'");$q->execute([$trx,$row['id']]);header('Location: '.rtrim($_ENV['APP_URL'],'/').'/?p=payment-result&status=success');exit;}
$q=db()->prepare("UPDATE payments SET status='failed',updated_at=NOW() WHERE id=? AND status='pending'");$q->execute([$row['id']]);header('Location: '.rtrim($_ENV['APP_URL'],'/').'/?p=payment-result&status=failed');exit;
}catch(Throwable $e){error_log('PayBridge callback: '.$e->getMessage());http_response_code(502);exit('Payment verification failed. Contact merchant support.');}
