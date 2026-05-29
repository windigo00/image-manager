# Agent Instructions for Image Manager

## Overview
Indexes A1111/ForgeUI images into MySQL, extracting metadata and providing a web gallery with keyword-based NSFW detection.

## Setup
1. **Configure Environment**: Copy `config.env.sample` to `config.env`. Update DB credentials and paths (`IMAGE_SOURCE_DIR`, `NSFW_DEST_DIR`).
2. **Initialize Database**: Run once:
   ```bash
   php -r "require 'src/bootstrap.php'; \$pdo = AI\ImageManager\Services\DbConnectionService::getDb(); \$pdo->exec(file_get_contents('schema.sql'));"
   ```

## Running the Application
* **Indexer (CLI)**: `php .\bin\indexer.php --source "C:\Path\To\Images"`
* **Gallery (Web)**: `cd web && php -S localhost:8000`

## Development & Testing
* **Testing**: `./vendor/bin/phpunit`
* **Autoloading**: PSR-4 (`AI\ImageManager\` -> `src/`)

## Key Directories
* `bin/`: CLI tools (e.g., `indexer.php`).
* `src/`: Core logic (Models, Services, Controllers).
* `web/`: Web entrypoint and templates.
* `tests/`: Unit tests.

## Important Notes
* **NSFW Detection**: Uses keyword matching from `nsfw_patterns.txt`. Set `NSFW_DRY_RUN=true` in `config.env` to only log matches instead of moving files.
* **Database**: Requires MySQL/MariaDB.
* **Metadata Extraction**: Supports various keys for prompts, models, etc., as configured in `config.env`.
