<?php
require __DIR__.'/app.php';require_login();
$secret=require __DIR__.'/storage/config.php';
if(empty($secret['secret'])){ $secret['secret']=bin2hex(random_bytes(32));file_put_contents(__DIR__.'/storage/config.php',"<?php return ".var_export($secret,true).";");chmod(__DIR__.'/storage/config.php',0600);}
$db->exec("CREATE TABLE IF NOT EXISTS users(id BIGINT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(120) NOT NULL,email VARCHAR(190) NOT NULL UNIQUE,password_hash VARCHAR(255) NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->exec("CREATE TABLE IF NOT EXISTS settings(setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->exec("CREATE TABLE IF NOT EXISTS campaign_recipients(id BIGINT AUTO_INCREMENT PRIMARY KEY,campaign_id BIGINT NOT NULL,contact_id BIGINT NOT NULL,status ENUM('pending','sent','failed','skipped') DEFAULT 'pending',error TEXT NULL,sent_at DATETIME NULL,UNIQUE KEY campaign_contact(campaign_id,contact_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$cols=$db->query("SHOW COLUMNS FROM contacts")->fetchAll(PDO::FETCH_COLUMN);
if(!in_array('consent',$cols))$db->exec("ALTER TABLE contacts ADD consent ENUM('unknown','subscribed','unsubscribed') DEFAULT 'unknown'");
if(!in_array('unsubscribe_token',$cols)){$db->exec("ALTER TABLE contacts ADD unsubscribe_token CHAR(64) NULL");foreach($db->query('SELECT id,email FROM contacts')->fetchAll() as $r){$t=hash_hmac('sha256',strtolower($r['email']),$secret['secret']);$q=$db->prepare('UPDATE contacts SET unsubscribe_token=? WHERE id=?');$q->execute([$t,$r['id']]);}}
?><!doctype html><meta charset="utf-8"><h1>Upgrade complete</h1><p>Remove upgrade.php now.</p>