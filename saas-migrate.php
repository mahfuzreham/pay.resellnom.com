<?php
/**
 * HostMarketer SaaS foundation migration.
 * Run from CLI: php saas-migrate.php --confirm
 * Back up files and database before running. This migration is additive and preserves legacy records.
 */
require __DIR__ . '/app.php';
if (PHP_SAPI !== 'cli' || !in_array('--confirm', $argv ?? [], true)) {
    http_response_code(403);
    exit("CLI only. Run: php saas-migrate.php --confirm\n");
}
function hm_table_exists(PDO $db, string $table): bool {
    $q=$db->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?");
    $q->execute([$table]);
    return (bool)$q->fetchColumn();
}
function hm_column_exists(PDO $db, string $table, string $column): bool {
    $q=$db->query("SHOW COLUMNS FROM `".$table."`");
    foreach($q->fetchAll(PDO::FETCH_COLUMN) as $name) if($name===$column) return true;
    return false;
}
function hm_index_exists(PDO $db, string $table, string $index): bool {
    $q=$db->prepare("SHOW INDEX FROM `".$table."` WHERE Key_name=?");
    $q->execute([$index]);
    return (bool)$q->fetch();
}
$lock=$db->query("SELECT GET_LOCK('hostmarketer_saas_migration',30)")->fetchColumn();
if((int)$lock!==1) exit("Could not acquire migration lock.\n");
try {
    foreach(['database/saas_foundation.sql','database/platform_schema.sql'] as $schemaFile){$ddl=file_get_contents(__DIR__.'/'.$schemaFile);foreach(array_filter(array_map('trim',explode(';',$ddl))) as $statement)$db->exec($statement);}
    // Fail clearly if any required platform table was not created by the schema files.
    $requiredPlatformTables = [
        'platform_admins',
        'platform_payment_gateways',
        'platform_payment_attempts',
        'platform_payment_events',
        'platform_security_events',
        'platform_rate_limits',
        'platform_audit_log',
    ];
    foreach ($requiredPlatformTables as $table) {
        if (!hm_table_exists($db, $table)) {
            throw new RuntimeException(
                "Required platform table '{$table}' is missing after schema import. Check database/platform_schema.sql and database permissions."
            );
        }
    }
    $user=$db->query("SELECT id,name,email FROM users ORDER BY id LIMIT 1")->fetch();
    if(!$user) throw new RuntimeException('No administrator exists. Complete the original installation first.');
    $db->prepare('INSERT IGNORE INTO platform_admins(user_id) VALUES(?)')->execute([$user['id']]);
    $slug='legacy-'.substr(hash('sha256',(string)$user['email']),0,12);
    $q=$db->prepare("SELECT id FROM tenants WHERE slug=?");$q->execute([$slug]);$tenantId=$q->fetchColumn();
    if(!$tenantId){
        $q=$db->prepare("INSERT INTO tenants(name,slug,status) VALUES(?,?,'active')");
        $q->execute([trim($user['name'])?:'Legacy Workspace',$slug]);$tenantId=(int)$db->lastInsertId();
    } else $tenantId=(int)$tenantId;
    $q=$db->prepare("INSERT IGNORE INTO tenant_users(tenant_id,user_id,role) SELECT ?,id,IF(id=?,'owner','admin') FROM users");
    $q->execute([$tenantId,$user['id']]);
    $tables=['brands','contacts','campaigns','campaign_recipients','contact_brands','imports','hosting_services','social_posts'];
    foreach($tables as $table){
        if(!hm_table_exists($db,$table)) continue;
        if(!hm_column_exists($db,$table,'tenant_id')) $db->exec("ALTER TABLE `$table` ADD tenant_id BIGINT UNSIGNED NULL");
        $q=$db->prepare("UPDATE `$table` SET tenant_id=? WHERE tenant_id IS NULL OR tenant_id=0");
        $q->execute([$tenantId]);
        if(!hm_index_exists($db,$table,'idx_'.$table.'_tenant')) $db->exec("ALTER TABLE `$table` ADD INDEX `idx_".$table."_tenant` (tenant_id)");
        $db->exec("ALTER TABLE `$table` MODIFY tenant_id BIGINT UNSIGNED NOT NULL");
    }
    if(hm_index_exists($db,'contacts','email')) $db->exec("ALTER TABLE contacts DROP INDEX email");
    if(!hm_index_exists($db,'contacts','uq_contacts_tenant_email')) $db->exec("ALTER TABLE contacts ADD UNIQUE KEY uq_contacts_tenant_email(tenant_id,email)");
    $flag=$db->prepare("SELECT setting_value FROM settings WHERE setting_key='saas_unsubscribe_tokens_v1'");$flag->execute();
    if($flag->fetchColumn()===false){$cfg=require __DIR__.'/storage/config.php';$rows=$db->query('SELECT id,email,tenant_id FROM contacts')->fetchAll();$up=$db->prepare('UPDATE contacts SET unsubscribe_token=? WHERE id=?');foreach($rows as $row)$up->execute([hash_hmac('sha256',(int)$row['tenant_id'].'|'.strtolower($row['email']),$cfg['secret']),$row['id']]);$db->prepare("INSERT INTO settings(setting_key,setting_value) VALUES('saas_unsubscribe_tokens_v1','1')")->execute();}
    if(hm_table_exists($db,'hosting_services')){
        if(!hm_column_exists($db,'hosting_services','external_id')) $db->exec("ALTER TABLE hosting_services ADD external_id VARCHAR(190) NULL");
        if(!hm_column_exists($db,'hosting_services','connector_id')) $db->exec("ALTER TABLE hosting_services ADD connector_id BIGINT UNSIGNED NULL");
        if(!hm_index_exists($db,'hosting_services','uq_hosting_external')) $db->exec("ALTER TABLE hosting_services ADD UNIQUE KEY uq_hosting_external(tenant_id,connector_id,external_id)");
    }
    foreach(['email_consent','sms_consent','whatsapp_consent'] as $consentColumn) if(!hm_column_exists($db,'contacts',$consentColumn)) $db->exec("ALTER TABLE contacts ADD $consentColumn ENUM('unknown','subscribed','unsubscribed') NOT NULL DEFAULT 'unknown'");
    if(!hm_column_exists($db,'campaigns','channel')) $db->exec("ALTER TABLE campaigns ADD channel VARCHAR(20) NOT NULL DEFAULT 'email'");
    if(!hm_column_exists($db,'campaigns','tracking_enabled')) $db->exec("ALTER TABLE campaigns ADD tracking_enabled TINYINT(1) NOT NULL DEFAULT 1");
    if(!hm_column_exists($db,'campaigns','tracking_window_days')) $db->exec("ALTER TABLE campaigns ADD tracking_window_days SMALLINT UNSIGNED NOT NULL DEFAULT 30");
    $db->exec("INSERT IGNORE INTO billing_plans(code,name,monthly_price,currency,included_contacts,included_emails,max_users) VALUES ('starter','Starter',0,'USD',1000,1000,1),('growth','Growth',29,'USD',10000,25000,5),('agency','Agency',99,'USD',50000,150000,20)");
    $q=$db->prepare("SELECT id FROM billing_plans WHERE code='starter'");$q->execute();$planId=(int)$q->fetchColumn();
    $q=$db->prepare("SELECT id FROM tenant_subscriptions WHERE tenant_id=? ORDER BY id DESC LIMIT 1");$q->execute([$tenantId]);
    if(!$q->fetchColumn()){
        $q=$db->prepare("INSERT INTO tenant_subscriptions(tenant_id,plan_id,status,billing_mode,trial_ends_at) VALUES(?,?,'active','both',DATE_ADD(NOW(),INTERVAL 14 DAY))");
        $q->execute([$tenantId,$planId]);
    }
    echo "SaaS foundation migration completed. Legacy workspace tenant ID: {$tenantId}\n";
    echo "Migration complete. Validate tenant isolation, connector sync, SMTP and attribution on staging before production rollout.\n";
} finally {
    $db->query("SELECT RELEASE_LOCK('hostmarketer_saas_migration')");
}
