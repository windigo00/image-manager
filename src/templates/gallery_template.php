<?php
/**
 * gallery_template.php - The presentation layer for the image gallery.
 */
?>
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>AI Image Gallery</title>
        <link rel="stylesheet" href="styles.css"/>
    </head>
    <body>

        <!-- Sidebar -->
        <aside class="sidebar">
            <h1>AI Image Gallery</h1>

            <form method="get" action="">
                <h2>Search</h2>
                <input type="text" name="q" placeholder="Search prompts..." value="<?= $filters['q'] ?? '' ?>">

                <h2>Filter</h2>
                <label style="font-size:0.8rem;color:#888;">NSFW</label>
                <select name="nsfw">
                    <option value="hide" <?= ($filters['nsfw'] ?? '') === 'hide' ? 'selected' : '' ?>>Hide NSFW</option>
                    <option value="show" <?= ($filters['nsfw'] ?? '') === 'show' ? 'selected' : '' ?>>Show All</option>
                    <option value="nsfw-only" <?= ($filters['nsfw'] ?? '') === 'nsfw-only' ? 'selected' : '' ?>>NSFW Only</option>
                </select>

                <label style="font-size:0.8rem;color:#888;">Model</label>
                <select name="model">
                    <option value="">All Models</option>
                    <?php foreach ($models as $m): ?>
                        <option value="<?= htmlspecialchars($m) ?>" <?= ($filters['model'] ?? '') === $m ? 'selected' : '' ?>><?= htmlspecialchars($m) ?></option>
                    <?php endforeach; ?>
                </select>

                <label style="font-size:0.8rem;color:#888;">Tag</label>
                <input type="text" name="tag" placeholder="Exact tag..." value="<?= htmlspecialchars($filters['tag'] ?? '') ?>">

                <label style="font-size:0.8rem;color:#888;">Min Width / Height</label>
                <div style="display:flex;gap:4px;">
                    <input type="number" name="min_width" value="<?= htmlspecialchars((string) ($filters['min_width'] ?? '')) ?>" placeholder="W">
                    <input type="number" name="min_height" value="<?= htmlspecialchars((string) ($filters['min_height'] ?? '')) ?>" placeholder="H">
                </div>

                <h2>Sort</h2>
                <select name="sort">
                    <option value="newest" <?= ($sort ?? '') === 'newest' ? 'selected' : '' ?>>Newest First</option>
                    <option value="oldest" <?= ($sort ?? '') === 'oldest' ? 'selected' : '' ?>>Oldest First</option>
                    <option value="seed" <?= ($sort ?? '') === 'seed' ? 'selected' : '' ?>>By Seed</option>
                    <option value="width" <?= ($sort ?? '') === 'width' ? 'selected' : '' ?>>By Size</option>
                </select>

                <button type="submit">Apply</button>
            </form>

            <h2>Top Tags</h2>
            <div class="tag-cloud">
                <?php foreach ($tags as $t): ?>
                    <a href="?tag=<?= urlencode($t['tag']) ?>&nsfw=<?= urlencode($filters['nsfw'] ?? 'hide') ?>&sort=<?= urlencode($sort ?? 'newest') ?>">
                        <?= htmlspecialchars($t['tag']) ?> <span class="tag-count">(<?= $t['cnt'] ?>)</span>
                    </a>
                <?php endforeach; ?>
            </div>

            <h2>Models</h2>
            <div class="model-list">
                <?php foreach ($models as $m): ?>
                    <a href="?model=<?= urlencode($m) ?>&nsfw=<?= urlencode($filters['nsfw'] ?? 'hide') ?>&sort=<?= urlencode($sort ?? 'newest') ?>"><?= htmlspecialchars($m) ?></a>
                <?php endforeach; ?>
            </div>

            <div class="stats">
                <?= number_format((int) $totalCount) ?> images found
            </div>
        </aside>

        <!-- Main Content -->
        <main class="main">
            <div class="results-info">
                Showing <?= min($offset + $perPage, $totalCount) ?> of <?= $totalCount ?> images (Page <?= $page ?> of <?= $totalPages ?>)
            </div>

            <div class="grid">
                <?php
                foreach ($images as $img):
                    $thumb = $imageService->getThumbnailPath($img['file_path']);
                    ?>
                    <div class="card" onclick='openModal(<?= json_encode($img) ?>)'>
                        <?php if ($thumb): ?>
                            <img src="gallery.php?id=<?= $img['id'] ?>" alt="" loading="lazy">
                        <?php else: ?>
                            <img src="<?= htmlspecialchars($img['file_path']) ?>" alt="" loading="lazy">
                        <?php endif; ?>
                        <?php if ($img['nsfw_flag']): ?>
                            <span class="nsfw-badge">NSFW</span>
    <?php endif; ?>
                        <div class="info">
                            <div class="dim"><?= $img['width'] ?>×<?= $img['height'] ?></div>
                            <div class="model"><?= htmlspecialchars($img['model'] ?: 'unknown') ?></div>
                            <div class="prompt-preview"><?= htmlspecialchars(mb_strimwidth($img['prompt'] ?? '', 0, 100, '...')) ?></div>
                        </div>
                    </div>
<?php endforeach; ?>
            </div>

                <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?= $page - 1 ?>&q=<?= urlencode($filters['q'] ?? '') ?>&tag=<?= urlencode($filters['tag'] ?? '') ?>&model=<?= urlencode($filters['model'] ?? '') ?>&nsfw=<?= urlencode($filters['nsfw'] ?? 'hide') ?>&sort=<?= urlencode($sort ?? 'newest') ?>&min_width=<?= $filters['min_width'] ?? '' ?>&min_height=<?= $filters['min_height'] ?? '' ?>">‹ Prev</a>
                    <?php endif; ?>
                    <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                        <a href="?page=<?= $p ?>&q=<?= urlencode($filters['q'] ?? '') ?>&tag=<?= urlencode($filters['tag'] ?? '') ?>&model=<?= urlencode($filters['model'] ?? '') ?>&nsfw=<?= urlencode($filters['nsfw'] ?? 'hide') ?>&sort=<?= urlencode($sort ?? 'newest') ?>&min_width=<?= $filters['min_width'] ?? '' ?>&min_height=<?= $filters['min_height'] ?? '' ?>" class="<?= $p === $page ? 'current' : '' ?>"><?= $p ?></a>
                    <?php endfor; ?>
                    <?php if ($page < $totalPages): ?>
                        <a href="?page=<?= $page + 1 ?>&q=<?= urlencode($filters['q'] ?? '') ?>&tag=<?= urlencode($filters['tag'] ?? '') ?>&model=<?= urlencode($filters['model'] ?? '') ?>&nsfw=<?= urlencode($filters['nsfw'] ?? 'hide') ?>&sort=<?= urlencode($sort ?? 'newest') ?>&min_width=<?= $filters['min_width'] ?? '' ?>&min_height=<?= $filters['min_height'] ?? '' ?>">Next ›</a>
                <?php endif; ?>
                </div>
<?php endif; ?>
        </main>

        <!-- Modal -->
        <div class="modal-overlay" id="modal">
            <button class="close-btn" onclick="closeModal()">✕</button>
            <div class="modal">
                <div class="img-side"><img id="modal-img" src=""></div>
                <div class="detail-side">
                    <h3>File</h3>
                    <p class="meta" id="modal-file"></p>
                    <h3>Dimensions</h3>
                    <p class="meta" id="modal-dim"></p>
                    <h3>Model</h3>
                    <p class="meta" id="modal-model"></p>
                    <h3>Parameters</h3>
                    <p class="meta" id="modal-params"></p>
                    <h3>Prompt</h3>
                    <p id="modal-prompt"></p>
                    <h3>Negative Prompt</h3>
                    <p id="modal-negprompt"></p>
                    <h3>Tags</h3>
                    <div class="tag-cloud" id="modal-tags"></div>
                </div>
            </div>
        </div>

        <script>
            function openModal(img) {
                document.getElementById('modal-img').src = 'gallery.php?id=' + img.id + '&full=1';
                document.getElementById('modal-file').textContent = img.file_name || '';
                document.getElementById('modal-dim').textContent = img.width + '×' + img.height;
                document.getElementById('modal-model').textContent = img.model || 'unknown';
                document.getElementById('modal-params').textContent =
                        (img.seed ? 'Seed: ' + img.seed + '  ' : '') +
                        (img.steps ? 'Steps: ' + img.steps + '  ' : '') +
                        (img.cfg_scale ? 'CFG: ' + img.cfg_scale + '  ' : '');
                document.getElementById('modal-prompt').textContent = img.prompt || '(none)';
                document.getElementById('modal-negprompt').textContent = img.negative_prompt || '(none)';
                document.getElementById('modal').classList.add('active');
            }
            function closeModal() {
                document.getElementById('modal').classList.remove('active');
            }
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape')
                    closeModal();
            });
        </script>

    </body>
</html>
