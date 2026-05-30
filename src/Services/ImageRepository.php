<?php

namespace AI\ImageManager\Services;

use PDO;
use PDOStatement;
use AI\ImageManager\Model\Image;
use AI\ImageManager\Model\Tag;

final class ImageRepository
{
    private PDOStatement $stmtPathExists;
    private PDOStatement $stmtInsert;
    private PDOStatement $stmtTagInsert;
    private PDOStatement $stmtMappingInsert;
    private PDOStatement $stmtNsfwLog;
    private PDOStatement $stmtImagePathUpdate;
    private PDOStatement $stmtUpdateMoveStatus;

    public function __construct(
        private DbConnectionService $connectionService,
    )
    {
    }

    public function initIndexerStatements()
    {
        $this->stmtPathExists = $this->connectionService->getPDO()->prepare("SELECT id FROM images WHERE file_path = :fp LIMIT 1");

        $this->stmtInsert = $this->connectionService->getPDO()->prepare("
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

        $this->stmtTagInsert = $this->connectionService->getPDO()->prepare("
            INSERT INTO tags (name)
            VALUES (:tag)
            ON DUPLICATE KEY UPDATE name = VALUES(name)
            ");
        $this->stmtMappingInsert = $this->connectionService->getPDO()->prepare("
            INSERT IGNORE INTO image_tag_mapping (image_id, tag_id)
            VALUES (:image_id, :tag_id)
            ");
        $this->stmtNsfwLog = $this->connectionService->getPDO()->prepare("
            INSERT INTO nsfw_moves (image_id, source_path, dest_path, status, created_at)
            VALUES (:image_id, :src, :dst, :status, NOW())
            ");

        $this->stmtImagePathUpdate = $this->connectionService->getPDO()->prepare("UPDATE images SET file_path = :new_fp WHERE id = :id");
        $this->stmtUpdateMoveStatus = $this->connectionService->getPDO()->prepare("UPDATE nsfw_moves SET status = 'moved' WHERE id = :id");
    }

    /**
     * @param array<string, mixed> $filters
     * @param string $sort
     * @param int $limit
     * @param int $offset
     *
     * @return \Iterator
     */
    public function findMany(array $filters = [], string $sort = 'newest', int $limit = 48, int $offset = 0): \Iterator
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
        $dataStmt = $this->connectionService->getPDO()->prepare($dataSql);
        foreach ($params as $k => $v) {
            $type = is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR;
            $dataStmt->bindValue($k, $v, $type);
        }
        $dataStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $dataStmt->execute();

        return $dataStmt->getIterator();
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
        $stmt = $this->connectionService->getPDO()->prepare($sql);
        foreach ($params as $k => $v) {
            $type = is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR;
            $stmt->bindValue($k, $v, $type);
        }
        $stmt->execute();
        return (int)$stmt->fetchColumn();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->connectionService->getPDO()->prepare("SELECT * FROM images WHERE id = ?");
        $stmt->execute([$id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ?: null;
    }

    public function getModels(): array
    {
        return $this->connectionService->getPDO()->query("SELECT DISTINCT model FROM images WHERE model != '' ORDER BY model LIMIT 50")->fetchAll(PDO::FETCH_COLUMN);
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
        $stmt = $this->connectionService->getPDO()->prepare($sql);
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
        ?float $cfg_scale,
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
            ':w' => $width,
            ':h' => $height,
            ':prompt' => $prompt,
            ':negprompt' => $negative_prompt,
            ':model' => $model,
            ':seed' => $seed,
            ':steps' => $steps,
            ':cfg' => $cfg_scale,
            ':sampler' => $sampler,
            ':nsfw' => $nsfw_flag ? 1 : 0,
            ':nsfwr' => $nsfw_reason ?? null,
            ':nsfws' => $nsfw_score,
        ]);
        return $this->connectionService->getPDO()->lastInsertId();
    }

    public function insertOrUpdateTag(string $tag): int
    {
        $this->stmtTagInsert->execute([':tag' => $tag]);
        $stmt = $this->connectionService->getPDO()->prepare("SELECT id FROM tags WHERE name = ?");
        $stmt->execute([$tag]);
        return (int) $stmt->fetchColumn();
    }

    public function linkImageTag(int $imageId, int $tagId): void
    {
        $this->stmtMappingInsert->execute([':image_id' => $imageId, ':tag_id' => $tagId]);
    }

    public function insertNsfwImageMove(int $imageId, string $filePath, string $destPath, string $status): void
    {
        $this->stmtNsfwLog->execute([':image_id' => $imageId, ':src' => $filePath, ':dst' => $destPath, ':status' => $status]);
    }

    public function updateImagePath(int $imageId, string $destPath): void
    {
        $this->stmtImagePathUpdate->execute([':new_fp' => $destPath, ':id' => $imageId]);
    }

    public function imagePathExists(string $filePath): bool
    {
        $this->stmtPathExists->execute([':fp' => $filePath]);
        return intval($this->stmtPathExists->fetchColumn()) > 0;
    }

    public function getPendingMoves() : array
    {
        $stmt = $this->connectionService->getPDO()->query("
            SELECT id, image_id, source_path, dest_path
            FROM nsfw_moves
            WHERE status = 'dry-run'
        ");
        return $stmt->fetchAll();
    }

    public function updateMoveStatus(int $id) : void
    {
        $this->stmtUpdateMoveStatus->execute([':id' => $id]);
    }

    public function beginTransaction(): void
    {
        $this->connectionService->getPDO()->beginTransaction();
    }

    public function commit(): void
    {
        $this->connectionService->getPDO()->commit();
    }

    public function rollBack(): void
    {
        $this->connectionService->getPDO()->rollBack();
    }
}
