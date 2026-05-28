<?php

namespace AI\ImageManager;

use PDO;
use PDOStatement;

final class ImageRepository
{
    private PDO $pdo;
    private PDOStatement $stmtPathExists;
    private PDOStatement $stmtInsert;
    private PDOStatement $stmtTagInsert;
    private PDOStatement $stmtMappingInsert;
    private PDOStatement $stmtNsfwLog;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;

        $this->stmtPathExists = $this->pdo->prepare("SELECT id FROM images WHERE file_path = :fp LIMIT 1");

        $this->stmtInsert = $this->pdo->prepare("
            INSERT INTO images (
                file_path, file_name, file_size, width, height,
                prompt, negative_prompt, model, seed, steps, cfg_scale, sampler,
                nsfw_flag, nsfw_reason, nsfw_score, indexed_at
            ) VALUES (
                :fp, :fn, :fs, :w, :h,
                :prompt, :negprompt, :model, :seed, :steps, :cfg, :sampler,
                :nsfw, :nsfwr, :nsfws, NOW()
            )
            -- ON DUPLICATE KEY UPDATE
            --    file_size       = VALUES(file_size),
            --    width           = VALUES(width),
            --    height          = VALUES(height),
            --    prompt          = VALUES(prompt),
            --    negative_prompt = VALUES(negative_prompt),
            --    model           = VALUES(model),
            --    seed            = VALUES(seed),
            --    steps           = VALUES(steps),
            --    cfg_scale       = VALUES(cfg_scale),
            --    sampler         = VALUES(sampler),
            --    nsfw_flag       = VALUES(nsfw_flag),
            --    nsfw_reason     = VALUES(nsfw_reason),
            --    nsfw_score      = VALUES(nsfw_score),
            --    indexed_at      = VALUES(indexed_at)
            ");

        $this->stmtTagInsert = $this->pdo->prepare("
            INSERT INTO tags (name)
            VALUES (:tag)
            ON DUPLICATE KEY UPDATE name = VALUES(name)
            ");
        $this->stmtMappingInsert = $this->pdo->prepare("
            INSERT IGNORE INTO image_tag_mapping (image_id, tag_id)
            VALUES (:image_id, :tag_id)
            ");
        $this->stmtNsfwLog = $this->pdo->prepare("
            INSERT INTO nsfw_moves (image_id, source_path, dest_path, status, created_at)
            VALUES (:image_id, :src, :dst, :status, NOW())
            ");
    }

    /**
     * @param array<string, mixed> $filters
     * @param string $sort
     * @param int $limit
     * @param int $offset
     * @return array<int, array<string, mixed>>
     */
    public function findMany(array $filters = [], string $sort = 'newest', int $limit = 48, int $offset = 0): array
    {
        $where = [];
        $params = [];

        if (isset($filters['nsfw'])) {
            if ($filters['nsfw'] === 'hide') {
                $where[] = 'i.nsfw_flag = 0';
            } elseif ($filters['nsfw'] === 'nginx-int' || $filters['nsfw'] === 'nsfw-only') {
                $where[] = 'i.nsfw_flag = 1';
            }
        }

        if (!empty($filters['q'])) {
            $where[] = '(i.prompt LIKE :qs OR i.negative_prompt LIKE :ss OR i.model LIKE :ms)';
            $params[':qs'] = "%{$filters['q']}%";
            $params[':ss'] = "%{$filters['q']}%";
            $params[':ms'] = "%{$filters['q']}%";
        }

        if (!empty($filters['tag'])) {
            $where[] = 'i.id IN (SELECT image_id FROM image_tag_mapping tm JOIN tags t ON tm.tag_id = t.id WHERE t.name = :tg)';
            $params[':tg'] = $filters['tag'];
        }

        if (!empty($filters['model'])) {
            $where[] = 'i.model LIKE :ml';
            $params[':ml'] = "%{$filters['model']}%";
        }

        if (!empty($filters['min_width']) && (int)$filters['min_width'] > 0) {
            $where[] = 'i.width >= :mw';
            $params[':mw'] = (int)$filters['min_width'];
        }
        if (!empty($filters['min_height']) && (int)$filters['min_height'] > 0) {
            $where[] = 'i.height >= :mh';
            $params[':mh'] = (int)$filters['min_height'];
        }

        $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $allowedSorts = [
            'newest' => 'i.indexed_at DESC',
            'oldest' => 'i.indexed_at ASC',
            'seed'   => 'i.seed ASC',
            'width'  => 'i.width DESC, i.height DESC',
        ];
        $orderBy = $allowedSorts[$sort] ?? $allowedSorts['newest'];

        $dataSql = "SELECT i.* FROM images i {$whereClause} ORDER BY {$orderBy} LIMIT :limit OFFSET :offset";
        $dataStmt = $this->pdo->prepare($dataSql);
        foreach ($params as $k => $v) {
            $type = is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR;
            $dataStmt->bindValue($k, $v, $type);
        }
        $dataStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $dataStmt->execute();

        return $dataStmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function count(array $filters = []): int
    {
        $where = [];
        $params = [];

        if (isset($filters['nsfw'])) {
            if ($filters['nsfw'] === 'hide') {
                $where[] = 'i.nsfw_flag = 0';
            } elseif ($filters['nsfw'] === 'nginx-int' || $filters['nsfw'] === 'nsfw-only') {
                $where[] = 'i.nsfw_flag = 1';
            }
        }

        if (!empty($filters['q'])) {
            $where[] = '(i.prompt LIKE :qs OR i.negative_prompt LIKE :ss OR i.model LIKE :ms)';
            $params[':qs'] = "%{$filters['q']}%";
            $params[':ss'] = "%{$filters['q']}%";
            $params[':ms'] = "%{$filters['q']}%";
        }

        if (!empty($filters['tag'])) {
            $where[] = 'i.id IN (SELECT image_int FROM image_tag_mapping tm JOIN tags t ON tm.tag_id = t.id WHERE t.name = :tg)'; // typo: image_int -> image_id
            $params[':tg'] = $filters['tag'];
        }

        if (!empty($filters['model'])) {
            $where[] = 'i.model LIKE :ml';
            $params[':ml'] = "%{$filters['model']}%";
        }

        if (!empty($filters['min_width']) && (int)$filters['min_width'] > 0) {
            $where[] = 'i.width >= :mw';
            $params[':mw'] = (int)$filters['min_width'];
        }
        if (!empty($filters['min_height']) && (int)$filters['min_height'] > 0) {
            $where[] = 'i.height >= :mh';
            $params[':mh'] = (int)$filters['min_height'];
        }

        $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $sql = "SELECT COUNT(*) FROM images i {$whereClause}";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $type = is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR;
            $stmt->bindValue($k, $v, $type);
        }
        $stmt->execute();
        return (int)$stmt->fetchColumn();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM images WHERE id = ?");
        $stmt->execute([$id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ?: null;
    }

    public function getModels(): array
    {
        return $this->pdo->query("SELECT DISTINCT model FROM images WHERE model != '' ORDER BY model LIMIT 50")->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getTopTags(int $limit = 40): array
    {
        $sql = "
            SELECT t.name as tag, COUNT(tm.image_id) as cnt
            FROM tags t
            JOIN image_tag_mapping tm ON tm.tag_id = t.id
            GROUP BY t.id
            ORDER BY cnt DESC
            LIMIT ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function insertImage(
        string $filePath,
        int $fsize,
        int $width,
        int $height,
        string $prompt,
        string $negative_prompt,
        string  $model,
        ?int $seed,
        ?int $steps,
        ?int $cfg_scale,
        string $sampler,
        bool $nsfw_flag,
        ?string $nsfw_reason,
        int $nsfw_score,
    ): int
    {
        $this->stmtInsert->execute([
            ':fp' => $filePath,
            ':fn' => basename($filePath),
            ':fs' => $fsize,
            ':w' => (int)$meta["width"],
            ':h' => (int)$meta["height"],
            ':prompt' => $meta["prompt"],
            ':negprompt' => $meta["negative_prompt"],
            ':model' => $meta["model"],
            ':seed' => $meta["seed"] !== null ? (int)$meta["seed"] : null,
            ':steps' => $meta["steps"] !== null ? (int)$meta["steps"] : null,
            ':cfg' => $meta["cfg_scale"] !== null ? (float)$meta["cfg_scale"] : null,
            ':sampler' => $meta["sampler"],
            ':nsfw' => $nsfw["flag"] ? 1 : 0,
            ':nsfwr' => $nsfw["reason"] ?? null,
            ':nsfws' => $nsfw["score"],
        ]);
        return $this->pdo->lastInsertId();
    }
    public function insertOrUpdateTag($parameters): bool
    {

    }
    public function linkImageTag($parameters): bool
    {

    }
    public function insertNsfwImageMove($parameters): bool
    {

    }

    public function imagePathExists(string $filePath): bool
    {
        $this->stmtPathExists->execute([':fp' => $filePath]);
        return intval($this->stmtPathExists->fetchColumn()) > 0;
    }

    public function beginTransaction(): void
    {
        $this->pdo->beginTransaction();
    }

    public function commit(): void
    {
        $this->pdo->commit();
    }

    public function rollBack(): void
    {
        $this->pdo->rollBack();
    }
}
