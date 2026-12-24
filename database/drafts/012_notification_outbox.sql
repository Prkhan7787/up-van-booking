-- DRAFT 012 ONLY: sequence number is provisional until the authorized production migration ledger is checked.
-- Do not apply; this file is not evidence that version 012 is unused.
-- PROPOSAL ONLY: migration number intentionally unassigned pending live ledger confirmation.
-- Do not apply until the missing baseline and production ledger are reconciled.
CREATE TABLE notification_outbox (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  entity_id BIGINT UNSIGNED NOT NULL,
  event_type VARCHAR(40) NOT NULL,
  channel ENUM('email','calendar') NOT NULL DEFAULT 'email',
  audience VARCHAR(40) NOT NULL,
  dedupe_key VARCHAR(190) NOT NULL,
  payload JSON NOT NULL,
  status ENUM('pending','processing','accepted','failed','dead','simulated') NOT NULL DEFAULT 'pending',
  attempt_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  next_attempt_at DATETIME NULL,
  last_attempt_at DATETIME NULL,
  accepted_at DATETIME NULL,
  provider_resource_id VARCHAR(500) NULL,
  provider_request_id VARCHAR(100) NULL,
  error_code VARCHAR(100) NULL,
  error_message VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_outbox_dedupe (dedupe_key),
  KEY idx_outbox_pick (status,next_attempt_at,id),
  KEY idx_outbox_entity (entity_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
