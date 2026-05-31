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
        <link rel="stylesheet" href="styles_new.css"/>
        <!-- Three.js and OrbitControls -->
        <script type="importmap">
        {
            "imports": {
                "three": "https://unpkg.com/three@0.160.0/build/three.module.js",
                "three/addons/": "https://unpkg.com/three@0.160.0/examples/jsm/"
            }
        }
        </script>
    </head>
    <body class="gallery-page">

        <!-- Sidebar -->
        <aside class="sidebar">
            <h1 class="sidebar-title">AI Image Gallery</h1>

            <form method="get" action="" id="filter-form">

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


                <h2 class="sidebar-section-title">Search</h2>
                <input type="text" name="q" placeholder="Search prompts..." value="<?= htmlspecialchars($filters['q'] ?? '') ?>">

                <h2 class="sidebar-section-title">Filter</h2>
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

                <h2 class="sidebar-section-title">Sort</h2>
                <select name="sort">
                    <option value="newest" <?= ($sort ?? '') === 'newest' ? 'selected' : '' ?>>Newest First</option>
                    <option value="oldest" <?= ($sort ?? '') === 'oldest' ? 'selected' : '' ?>>Oldest First</option>
                    <option value="seed" <?= ($sort ?? '') === 'seed' ? 'selected' : '' ?>>By Seed</option>
                    <option value="width" <?= ($sort ?? '') === 'width' ? 'selected' : '' ?>>By Size</option>
                </select>

                <button type="submit">Apply</button>
            </form>

            <h2 class="sidebar-section-title">Top Tags</h2>
            <div class="tag-cloud">
                <?php foreach ($tags as $t): ?>
                    <a href="?tag=<?= urlencode($t['tag']) ?>&nsfw=<?= urlencode($filters['nsfw'] ?? 'hide') ?>&sort=<?= urlencode($sort ?? 'newest') ?>">
                        <?= htmlspecialchars($t['tag']) ?> <span class="tag-count">(<?= $t['cnt'] ?>)</span>
                    </a>
                <?php endforeach; ?>
            </div>

            <h2 class="sidebar-section-title">Models</h2>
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
            <div class="gallery-controls">
                <div class="results-info">
                    Showing <?= min($offset + $perPage, $totalCount) ?> of <?= $totalCount ?> images
                </div>
                <div class="layout-selector-wrapper">
                    <label for="layout-selector">View Mode:</label>
                    <select id="layout-selector">
                        <option value="grid">3D Grid</option>
                        <option value="carousel">3D Carousel</option>
                    </select>
                </div>
            </div>

            <!-- 3D Canvas Container -->
            <div id="three-canvas-container"></div>
        </main>

        <!-- Modal -->
        <div class="modal-overlay" id="modal">
            <button class="close-btn" onclick="closeModal()">✕</button>
            <div class="modal">
                <div class="img-side"><img id="modal-img" src=""></div>
                <div class="detail-side">
                    <h3 class="modal-title">File</h3>
                    <p class="meta" id="modal-file"></p>
                    <h3 class="modal-title">Dimensions</h3>
                    <p class="meta" id="modal-dim"></p>
                    <h3 class="modal-title">Model</h3>
                    <p class="meta" id="modal-model"></p>
                    <h3 class="modal-title">Parameters</h3>
                    <p class="meta" id="modal-params"></p>
                    <h3 class="modal-title">Prompt</h3>
                    <p id="modal-prompt"></p>
                    <h3 class="modal-title">Negative Prompt</h3>
                    <p id="modal-negprompt"></p>
                    <h3 class="modal-title">Tags</h3>
                    <div class="tag-cloud" id="modal-tags"></div>
                </div>
            </div>
        </div>

        <!-- JavaScript for 3D Logic -->
        <script type="module" src="js/gallery.js"></script>

    </body>
</html>
