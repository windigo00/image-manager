<?php
/**
 * gallery.php - Web-based image gallery with search and filtering.
 * Served via: php -S localhost:8899 gallery.php
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

$pdo = getDb();

// ---- Request ----
$page       = max(1, (int)($_GET['page'] ?? 1));
$perPage    = GALLERY_PER_PAGE;
$offset     = ($page - 1) * $perPage;
$search     = trim($_GET['q'] ?? '');
$tag        = trim($_GET['tag'] ?? '');
$model      = trim($_GET['model'] ?? '');
$nsfwFilter = $_GET['nsfw'] ?? 'hide';   // hide | show | nsfw-only
$sort       = $_GET['sort'] ?? 'newest';  // newest | oldest | seed | width
$minWidth   = max(1, (int)($_GET['min_width'] ?? 0));
$minHeight  = max(1, (int)($_GET['min_height'] ?? 0));

// ---- Build Query ----
$where = [];
$params = [];

// NSFW filter
if ($nsfwFilter === 'hide') {
    $where[] = 'nsfw_flag = 0';
} elseif ($nsfwFilter === 'nsfw-only') {
    $where[] = 'nsfw_flag = 1';
}

// Search
if ($search !== '') {
    $where[] = '(prompt LIKE :qs OR negative_prompt LIKE :qs OR model LIKE :qs)';
    $params[':qs'] = "%{$search}%";
}

// Tag
if ($tag !== '') {
    $where[] = 'i.id IN (SELECT image_id FROM image_tags WHERE tag = :tg)';
    $params[':tg'] = $tag;
}

// Model
if ($model !== '') {
    $where[] = 'model LIKE :ml';
    $params[':ml'] = "%{$model}%";
}

// Min dimensions
if ($minWidth > 0) {
    $where[] = 'width >= :mw';
    $params[':mw'] = $minWidth;
}
if ($minHeight > 0) {
    $where[] = 'height >= :mh';
    $params[':mh'] = $minHeight;
}

$whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Sort
$allowedSorts = [
    'newest' => 'indexed_at DESC',
    'oldest' => 'indexed_at ASC',
    'seed'   => 'seed ASC',
    'width'  => 'width DESC, height DESC',
];
$orderBy = $allowedSorts[$sort] ?? $allowedSorts['newest'];

// ---- Count ----
$countSql = "SELECT COUNT(*) FROM images i {$whereClause}";
$countStmt = $pdo->prepare($countSql);
foreach ($params as $k => $v) {
    $countStmt->bindValue($k, $v);
}
$countStmt->execute();
$totalRecords = (int)$countStmt->fetchColumn();
$totalPages   = max(1, (int)ceil($totalRecords / $perPage));

// ---- Fetch ----
$dataSql = "SELECT * FROM images i {$whereClause} ORDER BY {$orderBy} LIMIT :limit OFFSET :offset";
$dataStmt = $pdo->prepare($dataSql);
foreach ($params as $k => $v) {
    $dataStmt->bindValue($k, $v);
}
$dataStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$dataStmt->execute();
$images = $dataStmt->fetchAll();

// ---- Fetch distinct models & top tags for sidebar ----
$models = $pdo->query("SELECT DISTINCT model FROM images WHERE model != '' ORDER BY model LIMIT 50")->fetchAll(PDO::FETCH_COLUMN);
$topTags = $pdo->query("
    SELECT tag, COUNT(*) as cnt FROM image_tags
    GROUP BY tag ORDER BY cnt DESC LIMIT 40
")->fetchAll(PDO::FETCH_ASSOC);

// ---- Helpers ----
function humanSize(int $bytes): string
{
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }
    return round($bytes, 1) . ' ' . $units[$i];
}

function esc(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function thumbPath(string $filePath): string
{
    $hash = md5($filePath);
    $dir  = THUMB_DIR . DIRECTORY_SEPARATOR . substr($hash, 0, 2);
    $name = substr($hash, 2) . '.jpg';
    $full = $dir . DIRECTORY_SEPARATOR . $name;

    if (is_file($full)) return $full;

    if (!is_dir($dir)) mkdir($dir, 0755, true);

    $img = @imagecreatefromstring(file_get_contents($filePath));
    if (!$img) return '';

    $w = imagesx($img);
    $h = imagesy($img);
    $tw = THUMB_MAX_DIM;
    $th = THUMB_MAX_DIM;

    if ($w > $tw || $h > $th) {
        $ratio = min($tw / $w, $th / $h);
        $nw = (int)($w * $ratio);
        $nh = (int)($h * $ratio);
    } else {
        $nw = $w;
        $nh = $h;
    }

    $thumb = imagecreatetruecolor($nw, $nh);
    imagecopyresampled($thumb, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagejpeg($thumb, $full, 80);
    imagedestroy($thumb);
    imagedestroy($img);

    return $full;
}

// ---- Render ----
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>AI Image Gallery</title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body {
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    background: #0f0f0f; color: #e0e0e0;
    display: flex; min-height: 100vh;
  }

  /* Sidebar */
  .sidebar {
    width: 280px; min-width: 280px; background: #1a1a1a;
    padding: 20px; overflow-y: auto; border-right: 1px solid #333;
    position: fixed; top: 0; left: 0; height: 100vh;
  }
  .sidebar h1 { font-size: 1.2rem; margin-bottom: 20px; color: #fff; }
  .sidebar h2 { font-size: 0.85rem; text-transform: uppercase; color: #888; margin: 16px 0 8px; }
  .sidebar input[type="text"], .sidebar input[type="number"], .sidebar select {
    width: 100%; padding: 8px; background: #2a2a2a; border: 1px solid #444;
    color: #e0e0e0; border-radius: 4px; margin-bottom: 8px; font-size: 0.9rem;
  }
  .sidebar input:focus, .sidebar select:focus { outline: none; border-color: #5b9; }
  .sidebar button {
    width: 100%; padding: 8px; background: #3a3; border: none;
    color: #fff; border-radius: 4px; cursor: pointer; font-size: 0.9rem; margin-top: 4px;
  }
  .sidebar button:hover { background: #4b4; }
  .tag-cloud { display: flex; flex-wrap: wrap; gap: 4px; }
  .tag-cloud a {
    background: #2a2a2a; color: #aaa; text-decoration: none;
    padding: 3px 8px; border-radius: 12px; font-size: 0.75rem;
    border: 1px solid #333;
  }
  .tag-cloud a:hover { background: #3a3; color: #fff; }
  .model-list a {
    display: block; color: #aaa; text-decoration: none; padding: 3px 0;
    font-size: 0.85rem;
  }
  .model-list a:hover { color: #5b9; }
  .stats { font-size: 0.8rem; color: #666; margin-top: 16px; }

  /* Main */
  .main { margin-left: 280px; flex: 1; padding: 20px; }
  .results-info { font-size: 0.85rem; color: #888; margin-bottom: 16px; }

  /* Grid */
  .grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
    gap: 16px;
  }
  .card {
    background: #1a1a1a; border-radius: 8px; overflow: hidden;
    cursor: pointer; transition: transform 0.15s, box-shadow 0.15s;
    position: relative;
  }
  .card:hover { transform: translateY(-2px); box-shadow: 0 4px 20px rgba(0,0,0,0.5); }
  .card img {
    width: 100%; display: block; aspect-ratio: auto;
    background: #111; min-height: 120px; object-fit: cover;
  }
  .card .info { padding: 8px; }
  .card .info .dim { font-size: 0.75rem; color: #888; }
  .card .info .model { font-size: 0.75rem; color: #5b9; margin-top: 2px; }
  .card .info .prompt-preview {
    font-size: 0.75rem; color: #aaa; margin-top: 4px;
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
  }
  .card .nsfw-badge {
    position: absolute; top: 8px; right: 8px; background: #c33; color: #fff;
    font-size: 0.65rem; padding: 2px 6px; border-radius: 4px;
  }

  /* Pagination */
  .pagination {
    display: flex; justify-content: center; gap: 8px; margin-top: 24px;
  }
  .pagination a, .pagination span {
    padding: 8px 12px; background: #1a1a1a; color: #aaa;
    text-decoration: none; border-radius: 4px; font-size: 0.85rem;
    border: 1px solid #333;
  }
  .pagination a:hover { background: #333; }
  .pagination .current { background: #3a3; color: #fff; border-color: #3a3; }

  /* Modal */
  .modal-overlay {
    display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%;
    background: rgba(0,0,0,0.9); z-index: 100; overflow-y: auto;
  }
  .modal-overlay.active { display: flex; justify-content: center; align-items: flex-start; padding: 40px 20px; }
  .modal {
    background: #1a1a1a; border-radius: 8px; max-width: 1200px; width: 100%;
    display: flex; overflow: hidden;
  }
  .modal .img-side { flex: 1; display: flex; align-items: center; justify-content: center; background: #000; min-height: 400px; }
  .modal .img-side img { max-width: 100%; max-height: 80vh; object-fit: contain; }
  .modal .detail-side {
    width: 360px; min-width: 360px; padding: 20px; overflow-y: auto;
    max-height: 90vh;
  }
  .modal .detail-side h3 { font-size: 0.8rem; text-transform: uppercase; color: #888; margin: 12px 0 4px; }
  .modal .detail-side p { font-size: 0.85rem; line-height: 1.5; color: #ccc; word-break: break-word; }
  .modal .detail-side .meta { font-size: 0.8rem; color: #888; }
  .modal .close-btn {
    position: fixed; top: 20px; right: 20px; background: #333; color: #fff;
    border: none; width: 40px; height: 40px; border-radius: 50%; font-size: 1.2rem;
    cursor: pointer; z-index: 101;
  }
  .modal .close-btn:hover { background: #555; }

  @media (max-width: 900px) {
    .sidebar { display: none; }
    .main { margin-left: 0; }
    .modal { flex-direction: column; }
    .modal .detail-side { width: 100%; min-width: 100%; max-height: none; }
  }
</style>
</head>
<body>

<!-- Sidebar -->
<aside class="sidebar">
  <h1>AI Image Gallery</h1>

  <form method="get" action="">
    <h2>Search</h2>
    <input type="text" name="q" placeholder="Search prompts..." value="<?= esc($search) ?>">

    <h2>Filter</h2>
    <label style="font-size:0.8rem;color:#888;">NSFW</label>
    <select name="nsfw">
      <option value="hide" <?= $nsfwFilter === 'hide' ? 'selected' : '' ?>>Hide NSFW</option>
      <option value="show" <?= $nsfwFilter === 'show' ? 'selected' : '' ?>>Show All</option>
      <option value="nsfw-only" <?= $nsfwFilter === 'nsfw-only' ? 'selected' : '' ?>>NSFW Only</option>
    </select>

    <label style="font-size:0.8rem;color:#888;">Model</label>
    <select name="model">
      <option value="">All Models</option>
      <?php foreach ($models as $m): ?>
        <option value="<?= esc($m) ?>" <?= $model === $m ? 'selected' : '' ?>><?= esc($m) ?></option>
      <?php endforeach; ?>
    </select>

    <label style="font-size:0.8rem;color:#888;">Tag</label>
    <input type="text" name="tag" placeholder="Exact tag..." value="<?= esc($tag) ?>">

    <label style="font-size:0.8rem;color:#888;">Min Width / Height</label>
    <div style="display:flex;gap:4px;">
      <input type="number" name="min_width" value="<?= $minWidth ?>" placeholder="W">
      <input type="number" name="min_height" value="<?= $minHeight ?>" placeholder="H">
    </div>

    <h2>Sort</h2>
    <select name="sort">
      <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest First</option>
      <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest First</option>
      <option value="seed" <?= $sort === 'seed' ? 'selected' : '' ?>>By Seed</option>
      <option value="width" <?= $sort === 'width' ? 'selected' : '' ?>>By Size</option>
    </select>

    <button type="submit">Apply</button>
  </form>

  <h2>Top Tags</h2>
  <div class="tag-cloud">
    <?php foreach ($topTags as $t): ?>
      <a href="?tag=<?= urlencode($t['tag']) ?>&nsfw=<?= esc($nsfwFilter) ?>&sort=<?= esc($sort) ?>">
        <?= esc($t['tag']) ?> <span style="opacity:0.5">(<?= $t['cnt'] ?>)</span>
      </a>
    <?php endforeach; ?>
  </div>

  <h2>Models</h2>
  <div class="model-list">
    <?php foreach ($models as $m): ?>
      <a href="?model=<?= urlencode($m) ?>&nsfw=<?= esc($nsfwFilter) ?>&sort=<?= esc($sort) ?>"><?= esc($m) ?></a>
    <?php endforeach; ?>
  </div>

  <div class="stats">
    <?= $totalRecords ?> images found
  </div>
</aside>

<!-- Main Content -->
<main class="main">
  <div class="results-info">
    Showing <?= min($offset + $perPage, $totalRecords) ?> of <?= $totalRecords ?> images (Page <?= $page ?> of <?= $totalPages ?>)
  </div>

  <div class="grid">
    <?php foreach ($images as $img):
      $thumb = thumbPath($img['file_path']);
    ?>
      <div class="card" onclick="openModal(<?= htmlspecialchars(json_encode($img)) ?>)">
        <?php if ($thumb): ?>
          <img src="thumb.php?path=<?= urlencode($img['file_path']) ?>" alt="" loading="lazy">
        <?php else: ?>
          <img src="<?= esc($img['file_path']) ?>" alt="" loading="lazy">
        <?php endif; ?>
        <?php if ($img['nsfw_flag']): ?>
          <span class="nsfw-badge">NSFW</span>
        <?php endif; ?>
        <div class="info">
          <div class="dim"><?= $img['width'] ?>×<?= $img['height'] ?></div>
          <div class="model"><?= esc($img['model'] ?: 'unknown') ?></div>
          <div class="prompt-preview"><?= esc(mb_strimwidth($img['prompt'] ?: '(no prompt)', 0, 100, '…')) ?></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($totalPages > 1): ?>
    <div class="pagination">
      <?php if ($page > 1): ?>
        <a href="?page=<?= $page - 1 ?>&q=<?= urlencode($search) ?>&tag=<?= urlencode($tag) ?>&model=<?= urlencode($model) ?>&nsfw=<?= esc($nsfwFilter) ?>&sort=<?= esc($sort) ?>&min_width=<?= $minWidth ?>&min_height=<?= $minHeight ?>">‹ Prev</a>
      <?php endif; ?>
      <?php
        $start = max(1, $page - 2);
        $end   = min($totalPages, $page + 2);
        for ($p = $start; $p <= $end; $p++):
      ?>
        <?php if ($p === $page): ?>
          <span class="current"><?= $p ?></span>
        <?php else: ?>
          <a href="?page=<?= $p ?>&q=<?= urlencode($search) ?>&tag=<?= urlencode($tag) ?>&model=<?= urlencode($model) ?>&nsfw=<?= esc($nsfwFilter) ?>&sort=<?= esc($sort) ?>&min_width=<?= $minWidth ?>&min_height=<?= $minHeight ?>"><?= $p ?></a>
        <?php endif; ?>
      <?php endfor; ?>
      <?php if ($page < $totalPages): ?>
        <a href="?page=<?= $page + 1 ?>&q=<?= urlencode($search) ?>&tag=<?= urlencode($tag) ?>&model=<?= urlencode($model) ?>&nsfw=<?= esc($nsfwFilter) ?>&sort=<?= esc($sort) ?>&min_width=<?= $minWidth ?>&min_height=<?= $minHeight ?>">Next ›</a>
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
  document.getElementById('modal-img').src = 'thumb.php?full=1&path=' + encodeURIComponent(img.file_path);
  document.getElementById('modal-file').textContent = img.file_name;
  document.getElementById('modal-dim').textContent = img.width + '×' + img.height + ' (' + img.file_size + ' bytes)';
  document.getElementById('modal-model').textContent = img.model || 'unknown';
  document.getElementById('modal-params').textContent =
    (img.seed ? 'Seed: ' + img.seed + '  ' : '') +
    (img.steps ? 'Steps: ' + img.steps + '  ' : '') +
    (img.cfg_scale ? 'CFG: ' + img.cfg_scale + '  ' : '') +
    (img.sampler ? 'Sampler: ' + img.sampler : '');
  document.getElementById('modal-prompt').textContent = img.prompt || '(none)';
  document.getElementById('modal-negprompt').textContent = img.negative_prompt || '(none)';
  document.getElementById('modal').classList.add('active');
}
function closeModal() {
  document.getElementById('modal').classList.remove('active');
}
document.getElementById('modal').addEventListener('click', function(e) {
  if (e.target === this) closeModal();
});
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') closeModal();
});
</script>

</body>
</html>
