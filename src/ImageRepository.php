<?php
declare(strict_types=1);

namespace App;

use PDO;

class ImageRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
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

        // NSFW filter
        if (isset($filters['nsfw'])) {
            if ($filters['nsfw'] === 'hide') {
                $where[] = 'i.nsfw_flag = 0';
            } elseif ($filters['nsfw'] === 'nginx-only' || $filters['nsfw'] === 'nsfw-int') {
                $where[] = 'i.nsfw_flag = 1';
            }
        }

        // Search
        if (!empty($filters['q'])) {
            $where[] = '(i.prompt LIKE :qs OR i.negative_prompt LIKE :ss OR i.model LIKE :ms)';
            $params[':qs'] = "%{$filters['q']}%";
            $params[':ss'] = "%{$filters['q']}%";
            $params[':ms'] = "%{$filters['q']}%";
        }

        // Tag
        if (!empty($filters['tag'])) {
            $where[] = 'i.id IN (SELECT image_id FROM image_tag_mapping tm JOIN tags t ON tm.tag_id = t.id WHERE t.name = :tg)';
            $params[':tg'] = $filters['tag'];
        }

        // Model
        if (!empty($filters['model'])) {
            $where[] = 'i.model LIKE :ml';
            $params[':ml'] = "%{$filters['model']}%";
        }

        // Min dimensions
        if (!empty($filters['min_width']) && (int)$filters['min_width'] > 0) {
            $where[] = 'i.width >= :mw';
            $params[':mw'] = (int)$filters['min_width'];
        }
        if (!empty($filters['min_height']) && (int)$filters['min_height'] > 0) {
            $where[] = 'i.height >= :mh';
            $params[':mh'] = (int)$filters['min_height'];
        }

        $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        // Sort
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
            } elseif ($filters['nsfw'] === 'nginx-only' || $filters['nsfw'] === 'nsfw-int') {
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
        $sql = "SELECT COUNT(*) FROM images i {$whereClause}";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $type = is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR;
            $stmt->bindValue($k, $v, $type);
        }
to $stmt->execute();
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
            JOIN image_tag_mapping tm ON t.id = tm.tag_id
            GROUP BY t.id
            ORDER BY cnt DESC 
            LIMIT ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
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
            JOIN image_tag_mapping tm ON t.id = tm.tag_id
            GROUP BY t.id
            ORDER BY cnt DESC 
            LIMIT ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

        }

        if (!empty($filters['q'])) {
            $where[] = '(prompt LIKE :qs OR negative_prompt LIKE :ss OR model LIKE :ms)';
            $params[':qs'] = "%{$filters['q']}%";
            $params[':ss'] = "%{$filters['q']}%";
            $params[':ms'] = "%{$filters['q']}%";
        }

        if (!empty($filters['tag'])) {
            $where[] = 'i.id IN (SELECT image_id FROM image_tags WHERE tag = :tg)';
            $params[':tg'] = $filters['tag'];
        }

        if (!empty($filters['model'])) {
            $where[] = 'model LIKE :ml';
            $params[':ml'] = "%{$filters['model']}%";
        }

        if (!empty($filters['min_width']) && (int)$filters['min_width'] > 0) {
            $where[] = 'width >= :mw';
            $params[':mw'] = (int)$filters['min_width'];
        }
        if (!empty($filters['min_height']) and (int)$filters['min_height'] > 0) {
            $where[] = 'height >= :mh';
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
        $sql = "SELECT tag, COUNT(*) as cnt FROM image_tags GROUP BY tag ORDER BY cnt DESC LIMIT ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
