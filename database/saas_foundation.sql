-- HostMarketer SaaS foundation. Apply with saas-migrate.php; do not run manually on production.
CREATE TABLE IF NOT EXISTS tenants (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(190) NOT NULL,
 slug VARCHAR(120) NOT NULL UNIQUE,
 status ENUM('trial','active','past_due','suspended','cancelled') NOT NULL DEFAULT 'trial',
 timezone VARCHAR(64) NOT NULL DEFAULT 'UTC',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS tenant_users (
 tenant_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT NOT NULL,
 role ENUM('owner','admin','marketer','analyst','billing') NOT NULL DEFAULT 'owner',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,user_id),
 INDEX(user_id),
 CONSTRAINT fk_tenant_users_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_tenant_users_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS billing_plans (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(60) NOT NULL UNIQUE,
 name VARCHAR(120) NOT NULL,
 monthly_price DECIMAL(12,2) NOT NULL DEFAULT 0,
 currency CHAR(3) NOT NULL DEFAULT 'USD',
 included_contacts INT UNSIGNED NOT NULL DEFAULT 1000,
 included_emails INT UNSIGNED NOT NULL DEFAULT 1000,
 max_users SMALLINT UNSIGNED NOT NULL DEFAULT 1,
 active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS tenant_subscriptions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 plan_id BIGINT UNSIGNED NOT NULL,
 status ENUM('trial','active','past_due','cancelled','expired') NOT NULL DEFAULT 'trial',
 billing_mode ENUM('monthly','credits','both') NOT NULL DEFAULT 'both',
 current_period_start DATETIME NULL,
 current_period_end DATETIME NULL,
 trial_ends_at DATETIME NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX(tenant_id,status),
 CONSTRAINT fk_subscription_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_subscription_plan FOREIGN KEY(plan_id) REFERENCES billing_plans(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS tenant_usage_ledger (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 event_type VARCHAR(50) NOT NULL,
 quantity BIGINT NOT NULL DEFAULT 0,
 unit VARCHAR(30) NOT NULL,
 reference_type VARCHAR(50) DEFAULT NULL,
 reference_id BIGINT UNSIGNED DEFAULT NULL,
 idempotency_key VARCHAR(190) DEFAULT NULL,
 meta_json JSON DEFAULT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_usage_idempotency(tenant_id,idempotency_key),
 INDEX(tenant_id,event_type,created_at),
 CONSTRAINT fk_usage_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS tenant_smtp_settings (
 tenant_id BIGINT UNSIGNED PRIMARY KEY,
 host VARCHAR(255) NOT NULL,
 port SMALLINT UNSIGNED NOT NULL DEFAULT 587,
 username VARCHAR(255) DEFAULT NULL,
 password_enc MEDIUMTEXT DEFAULT NULL,
 encryption ENUM('tls','ssl','none') NOT NULL DEFAULT 'tls',
 from_email VARCHAR(254) NOT NULL,
 from_name VARCHAR(190) NOT NULL DEFAULT 'HostMarketer',
 verified_at DATETIME DEFAULT NULL,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_smtp_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS tenant_channel_settings (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 channel ENUM('sms','whatsapp') NOT NULL,
 api_url TEXT,
 token_enc MEDIUMTEXT,
 sender VARCHAR(190) DEFAULT NULL,
 enabled TINYINT(1) NOT NULL DEFAULT 0,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_tenant_channel(tenant_id,channel),
 CONSTRAINT fk_channel_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS tenant_connectors (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 connector_type ENUM('whmcs_api','whmcs_mysql','generic_mysql','generic_api') NOT NULL,
 label VARCHAR(190) NOT NULL,
 base_url VARCHAR(500) DEFAULT NULL,
 host VARCHAR(255) DEFAULT NULL,
 database_name VARCHAR(190) DEFAULT NULL,
 username VARCHAR(190) DEFAULT NULL,
 credentials_enc MEDIUMTEXT,
 sync_enabled TINYINT(1) NOT NULL DEFAULT 1,
 sync_interval_days SMALLINT UNSIGNED NOT NULL DEFAULT 10,
 last_sync_at DATETIME DEFAULT NULL,
 next_sync_at DATETIME DEFAULT NULL,
 status ENUM('draft','active','error','disabled') NOT NULL DEFAULT 'draft',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX(tenant_id,status,next_sync_at),
 CONSTRAINT fk_connector_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS connector_sync_runs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 connector_id BIGINT UNSIGNED NOT NULL,
 status ENUM('running','completed','partial','failed') NOT NULL DEFAULT 'running',
 started_at DATETIME NOT NULL,
 finished_at DATETIME DEFAULT NULL,
 clients_seen INT UNSIGNED NOT NULL DEFAULT 0,
 clients_created INT UNSIGNED NOT NULL DEFAULT 0,
 clients_updated INT UNSIGNED NOT NULL DEFAULT 0,
 services_seen INT UNSIGNED NOT NULL DEFAULT 0,
 orders_seen INT UNSIGNED NOT NULL DEFAULT 0,
 error_summary TEXT,
 cursor_value TEXT,
 INDEX(tenant_id,started_at),
 CONSTRAINT fk_sync_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_sync_connector FOREIGN KEY(connector_id) REFERENCES tenant_connectors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS external_records (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 connector_id BIGINT UNSIGNED NOT NULL,
 record_type ENUM('client','service','product','order','invoice','transaction') NOT NULL,
 external_id VARCHAR(190) NOT NULL,
 contact_id BIGINT DEFAULT NULL,
 email VARCHAR(254) DEFAULT NULL,
 payload_json JSON DEFAULT NULL,
 source_updated_at DATETIME DEFAULT NULL,
 synced_at DATETIME NOT NULL,
 UNIQUE KEY uq_external_record(tenant_id,connector_id,record_type,external_id),
 INDEX(tenant_id,record_type,email),
 CONSTRAINT fk_external_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_external_connector FOREIGN KEY(connector_id) REFERENCES tenant_connectors(id) ON DELETE CASCADE,
 CONSTRAINT fk_external_contact FOREIGN KEY(contact_id) REFERENCES contacts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS campaign_tracking_clicks (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 campaign_id BIGINT NOT NULL,
 recipient_id BIGINT DEFAULT NULL,
 contact_id BIGINT DEFAULT NULL,
 tracking_token CHAR(64) NOT NULL UNIQUE,
 destination_url TEXT NOT NULL,
 clicked_at DATETIME NOT NULL,
 ip_hash CHAR(64) DEFAULT NULL,
 user_agent_hash CHAR(64) DEFAULT NULL,
 INDEX(tenant_id,campaign_id,clicked_at),
 CONSTRAINT fk_click_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_click_campaign FOREIGN KEY(campaign_id) REFERENCES campaigns(id) ON DELETE CASCADE,
 CONSTRAINT fk_click_recipient FOREIGN KEY(recipient_id) REFERENCES campaign_recipients(id) ON DELETE SET NULL,
 CONSTRAINT fk_click_contact FOREIGN KEY(contact_id) REFERENCES contacts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS purchase_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 connector_id BIGINT UNSIGNED DEFAULT NULL,
 campaign_id BIGINT DEFAULT NULL,
 contact_id BIGINT DEFAULT NULL,
 external_order_id VARCHAR(190) NOT NULL,
 customer_email VARCHAR(254) DEFAULT NULL,
 amount DECIMAL(14,2) DEFAULT NULL,
 currency CHAR(3) DEFAULT NULL,
 event_status ENUM('matched','attributed','refunded','cancelled') NOT NULL DEFAULT 'matched',
 attribution_method ENUM('tracking_click','order_metadata','email_time_match','manual') NOT NULL DEFAULT 'email_time_match',
 click_id BIGINT UNSIGNED DEFAULT NULL,
 ordered_at DATETIME DEFAULT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_purchase_order(tenant_id,external_order_id),
 INDEX(tenant_id,campaign_id,event_status,ordered_at),
 CONSTRAINT fk_purchase_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_purchase_connector FOREIGN KEY(connector_id) REFERENCES tenant_connectors(id) ON DELETE SET NULL,
 CONSTRAINT fk_purchase_campaign FOREIGN KEY(campaign_id) REFERENCES campaigns(id) ON DELETE SET NULL,
 CONSTRAINT fk_purchase_contact FOREIGN KEY(contact_id) REFERENCES contacts(id) ON DELETE SET NULL,
 CONSTRAINT fk_purchase_click FOREIGN KEY(click_id) REFERENCES campaign_tracking_clicks(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


CREATE TABLE IF NOT EXISTS tenant_webhook_keys (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 connector_id BIGINT UNSIGNED DEFAULT NULL,
 key_hash CHAR(64) NOT NULL,
 label VARCHAR(120) NOT NULL DEFAULT 'WHMCS attribution hook',
 active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 last_used_at DATETIME DEFAULT NULL,
 INDEX(tenant_id,active),
 CONSTRAINT fk_webhook_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_webhook_connector FOREIGN KEY(connector_id) REFERENCES tenant_connectors(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS billing_invoices (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 subscription_id BIGINT UNSIGNED DEFAULT NULL,
 invoice_number VARCHAR(80) NOT NULL,
 amount DECIMAL(12,2) NOT NULL,
 currency CHAR(3) NOT NULL DEFAULT 'USD',
 status ENUM('draft','unpaid','paid','void','refunded') NOT NULL DEFAULT 'unpaid',
 due_at DATETIME DEFAULT NULL,
 paid_at DATETIME DEFAULT NULL,
 payment_reference VARCHAR(190) DEFAULT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_tenant_invoice(tenant_id,invoice_number),
 INDEX(tenant_id,status,due_at),
 CONSTRAINT fk_billing_invoice_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_billing_invoice_subscription FOREIGN KEY(subscription_id) REFERENCES tenant_subscriptions(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hosting_services (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 contact_id BIGINT NOT NULL,
 brand_id INT NULL,
 service_type VARCHAR(80) NOT NULL,
 domain VARCHAR(190) DEFAULT '',
 status VARCHAR(30) DEFAULT 'active',
 next_due DATE NULL,
 amount DECIMAL(12,2) NULL,
 currency VARCHAR(8) DEFAULT 'BDT',
 tenant_id BIGINT UNSIGNED NOT NULL,
 connector_id BIGINT UNSIGNED DEFAULT NULL,
 external_id VARCHAR(190) DEFAULT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX(next_due),
 UNIQUE KEY uq_hosting_external(tenant_id,connector_id,external_id),
 CONSTRAINT fk_hosting_contact FOREIGN KEY(contact_id) REFERENCES contacts(id) ON DELETE CASCADE,
 CONSTRAINT fk_hosting_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_hosting_connector FOREIGN KEY(connector_id) REFERENCES tenant_connectors(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS social_posts (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 brand_id INT NULL,
 platform VARCHAR(30) NOT NULL,
 content MEDIUMTEXT NOT NULL,
 publish_at DATETIME NULL,
 status VARCHAR(20) DEFAULT 'draft',
 tenant_id BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX(tenant_id,publish_at),
 CONSTRAINT fk_social_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
