CREATE DATABASE IF NOT EXISTS image_gallery
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE image_gallery;

-- Main images table
CREATE TABLE IF NOT EXISTS images (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  file_path       VARCHAR(2048) NOT NULL,
  file_name       VARCHAR(512) NOT NULL,
  file_size       BIGINT UNSIGNED DEFAULT NULL,
  width           INT UNSIGNED DEFAULT NULL,
  height          INT UNSIGNED DEFAULT NULL,
  prompt          TEXT,
  negative_prompt TEXT,
  model           VARCHAR(512) DEFAULT NULL,
  seed            BIGINT DEFAULT NULL,
  steps           SMALLINT UNSIGNED DEFAULT NULL,
  cfg_scale       DECIMAL(4,2) DEFAULT NULL,
  sampler         VARCHAR(128) DEFAULT NULL,
  nsfw_flag       TINYINT(1) NOT NULL DEFAULT 0,
  nsfw_reason     VARCHAR(255) DEFAULT NULL,
  nsfw_score      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  indexed_at      DATETIME DEFAULT CURRENT_TIMESTAMP,
   UNIQUE KEY uk_file_path (file_path(768)),
  KEY idx_model (model),
  KEY idx_nsfw (nsfw_flag),
  KEY idx_indexed (indexed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fulltext index on prompt for search
ALTER TABLE images ADD FULLTEXT INDEX ft_prompt (prompt);

-- Normalized Tags table
CREATE TABLE IF NOT EXISTS tags (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name            VARCHAR(255) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8_unicode_ci;

-- Mapping table for images and tags
CREATE TABLE IF NOT EXISTS image_tag_mapping (
  image_id        BIGINT UNSIGNED NOT NULL,
  tag_id          BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (image_id, tag_id),
  CONSTRAINT fk_mapping_image
    FOREIGN KEY (image_id) REFERENCES images(id)
    ON DELETE CASCADE,
  CONSTRAINT fk_mapping_tag
    FOREIGN KEY (tag_id) REFERENCES tags(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- NSFW move log
CREATE TABLE IF NOT EXISTS nsfw_moves (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  image_id        BIGINT UNSIGNED DEFAULT NULL,
  source_path     VARCHAR(2048) NOT NULL,
  dest_path       VARCHAR(2048) NOT NULL,
  status          ENUM('dry-run','moved','failed') NOT NULL DEFAULT 'dry-run',
  created_at      DATETIME DEFAULT CURRENT_TIMESTAMP,
  KEY idx_status (status),
  CONSTRAINT fk_nsfw_moves_image
    FOREIGN KEY (image_id) REFERENCES images(id)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Fulltext index on prompt for search
ALTER TABLE images ADD FULLTEXT INDEX ft_prompt (prompt);

-- Tags extracted from prompt
CREATE TABLE IF NOT EXISTS image_tags (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  image_id        BIGINT UNSIGNED NOT NULL,
  tag             VARCHAR(255) NOT NULL,
  KEY idx_tag (tag),
  KEY idx_image_id (image_id),
  CONSTRAINT fk_image_tags_image
    FOREIGN KEY (image_id) REFERENCES images(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- NSFW move log (dry-run or executed moves)
CREATE TABLE IF NOT EXISTS nsfw_moves (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  image_id        BIGINT UNSIGNED DEFAULT NULL,
  source_path     VARCHAR(2048) NOT NULL,
  dest_path       VARCHAR(2048) NOT NULL,
  status          ENUM('dry-run','moved','failed') NOT NULL DEFAULT 'dry-run',
  created_at      DATETIME DEFAULT CURRENT_TIMESTAMP,
  KEY idx_status (status),
  CONSTRAINT fk_nsfw_moves_image
    FOREIGN KEY (image_id) REFERENCES images(id)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
