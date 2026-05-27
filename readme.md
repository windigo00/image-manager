# Project: Image Manager and Gallery
This code indeses existing images made in AUTOMATIC1111 UI and stores the information about them in Mysql database. It uses the same logic for parsing the prompt as A1111.

code for A1111: `c:\Ai\Forge`


## Project Structure

File	Purpose
config.php	DB connection, paths, settings
schema.sql	SQLite schema (run once)
index_cli.php	Indexing script (CLI, resumable)
index.php	Indexing script (web UI)
gallery.php	Image gallery with search/filter
thumb.php	Thumbnail serving endpoint
nsfw_patterns.txt	NSFW keyword list (editable)
nsfw_allowlist.txt	False-positive override (editable)
run_gallery.bat	One-click launch

## How to Use
1. Edit config.php — set $scanDir (your images folder), $nsfwDir, $dbFile, $nsfwMoveEnabled
2. Run schema — php -r "include 'config.php'; \$pdo->exec(file_get_contents('schema.sql'));"
3. Index images — php index_cli.php (or open http://localhost:8888/index.php in browser)
4. Launch gallery — double-click run_gallery.bat or php -S localhost:8888 gallery.php

## Gallery Features
- Full-text prompt search
- Filter by NSFW status, model, tag, min dimensions
- Sort by date, seed, size
- Tag cloud and model sidebar
- Click any image for full details modal
- Pagination (50 images/page)
- Dark theme, responsive layout

## Key Design Decisions
- MySQL database
- Resumable indexing with progress tracking
- NSFW detection is keyword-based (extendable)
- Move logging by default ($nsfwMoveEnabled = false), set to true to actually move
- Thumbnails cached in thumbs/ directory
- Built-in PHP server, no Apache/NGINX needed