<?php
require __DIR__.'/app.php';
$cfg=require __DIR__.'/storage/config.php';
if(empty($cfg['secret'])){$cfg['secret']=bin2hex(random_bytes(32));file_put_contents(__DIR__.'/storage/config.php',"<?php return ".var_export($cfg,true).";");chmod(__DIR__.'/storage/config.php',0600);}
$db->exec("CREATE TABLE IF NOT EXISTS users(id BIGINT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(120) NOT NULL,email VARCHAR(190) NOT NULL UNIQUE,password_hash VARCHAR(255) NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->exec("CREATE TABLE IF NOT EXISTS settings(setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->exec("CREATE TABLE IF NOT EXISTS imports(id BIGINT AUTO_INCREMENT PRIMARY KEY,brand_id INT NOT NULL,file_name VARCHAR(255),imported INT,skipped INT,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->exec("CREATE TABLE IF NOT EXISTS campaign_recipients(id BIGINT AUTO_INCREMENT PRIMARY KEY,campaign_id BIGINT NOT NULL,contact_id BIGINT NOT NULL,status ENUM('pending','sent','failed','skipped') DEFAULT 'pending',error TEXT NULL,sent_at DATETIME NULL,UNIQUE KEY campaign_contact(campaign_id,contact_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$cols=$db->query("SHOW COLUMNS FROM contacts")->fetchAll(PDO::FETCH_COLUMN);
if(!in_array('consent',$cols))$db->exec("ALTER TABLE contacts ADD consent ENUM('unknown','subscribed','unsubscribed') DEFAULT 'unknown'");
if(!in_array('unsubscribe_token',$cols)){$db->exec("ALTER TABLE contacts ADD unsubscribe_token CHAR(64) NULL");foreach($db->query('SELECT id,email FROM contacts')->fetchAll() as $r){$t=hash_hmac('sha256',strtolower($r['email']),$cfg['secret']);$q=$db->prepare('UPDATE contacts SET unsubscribe_token=? WHERE id=?');$q->execute([$t,$r['id']]);}}
$userCount=(int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
if($userCount===0){
 if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['create_admin'])){verify_csrf();$email=filter_var($_POST['email']??'',FILTER_VALIDATE_EMAIL);$password=$_POST['password']??'';$name=trim($_POST['name']??'Administrator');if(!$email||strlen($password)<12){$error='Valid email and password of at least 12 characters are required.';}else{$q=$db->prepare('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)');$q->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT)]);header('Location: index.php?p=login');exit;}}
 ?><!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Upgrade Portal</title><h1>Database upgrade complete</h1><p>Create the first administrator account to secure this existing installation.</p><?php if(!empty($error))echo '<p>'.htmlspecialchars($error).'</p>';?><form method="post"><input type="hidden" name="csrf" value="<?=htmlspecialchars(csrf())?>"><label>Name <input name="name" required></label><label>Email <input type="email" name="email" required></label><label>Password (12+ characters) <input type="password" name="password" minlength="12" required></label><button name="create_admin" value="1">Create administrator</button></form><?php exit;
}
if(!logged_in()){header('Location: index.php?p=login');exit;}
?><!doctype html><meta charset="utf-8"><h1>Upgrade complete</h1><p>Database migration completed. Remove upgrade.php now.</p>