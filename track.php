<?php
require __DIR__.'/app.php';
$token=trim($_GET['t']??'');if(!preg_match('/^[a-f0-9]{64}$/',$token)){http_response_code(404);exit('Link not found');}
$q=$db->prepare('SELECT id,destination_url FROM campaign_tracking_clicks WHERE tracking_token=?');$q->execute([$token]);$r=$q->fetch();if(!$r){http_response_code(404);exit('Link not found');}
$ip=$_SERVER['REMOTE_ADDR']??'';$ua=$_SERVER['HTTP_USER_AGENT']??'';
$q=$db->prepare('UPDATE campaign_tracking_clicks SET clicked_at=NOW(),ip_hash=?,user_agent_hash=? WHERE id=?');$q->execute([$ip?hash('sha256',$ip):null,$ua?hash('sha256',$ua):null,$r['id']]);
$destination=$r['destination_url'];$fragment='';$hashPos=strpos($destination,'#');if($hashPos!==false){$fragment=substr($destination,$hashPos);$destination=substr($destination,0,$hashPos);}$destination.=(str_contains($destination,'?')?'&':'?').'hm_click='.rawurlencode($token).$fragment;header('Cache-Control: no-store');header('Location: '.$destination,true,302);exit;
