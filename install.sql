CREATE TABLE IF NOT EXISTS wbm_regions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  keyword VARCHAR(180) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_region_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wbm_customers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_code VARCHAR(80) NOT NULL,
  customer_name VARCHAR(180) NOT NULL,
  phone VARCHAR(30) DEFAULT NULL,
  phone2 VARCHAR(30) DEFAULT NULL,
  address TEXT DEFAULT NULL,
  site_name VARCHAR(150) DEFAULT NULL,
  subscription_status VARCHAR(50) DEFAULT NULL,
  olt_name VARCHAR(150) DEFAULT NULL,
  odc_name VARCHAR(150) DEFAULT NULL,
  odp_name VARCHAR(150) DEFAULT NULL,
  latitude DECIMAL(10,7) DEFAULT NULL,
  longitude DECIMAL(10,7) DEFAULT NULL,
  region_id INT UNSIGNED DEFAULT NULL,
  source_updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_customer_code (customer_code),
  KEY idx_region (region_id),
  CONSTRAINT fk_customer_region FOREIGN KEY (region_id) REFERENCES wbm_regions(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wbm_incidents (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(180) NOT NULL,
  region_id INT UNSIGNED NOT NULL,
  incident_type VARCHAR(100) NOT NULL,
  description TEXT,
  status ENUM('active','resolved') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  resolved_at DATETIME DEFAULT NULL,
  KEY idx_incident_region (region_id),
  CONSTRAINT fk_incident_region FOREIGN KEY (region_id) REFERENCES wbm_regions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wbm_incident_recipients (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  incident_id BIGINT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  phone VARCHAR(30) NOT NULL,
  customer_name VARCHAR(180) NOT NULL,
  notice_type ENUM('incident','recovery') NOT NULL,
  send_status ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued',
  provider_response TEXT,
  sent_at DATETIME DEFAULT NULL,
  UNIQUE KEY uq_notice_customer (incident_id, customer_id, notice_type),
  KEY idx_notice_incident (incident_id),
  CONSTRAINT fk_notice_incident FOREIGN KEY (incident_id) REFERENCES wbm_incidents(id) ON DELETE CASCADE,
  CONSTRAINT fk_notice_customer FOREIGN KEY (customer_id) REFERENCES wbm_customers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
