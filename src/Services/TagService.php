<?php
declare(strict_types=1);

namespace AI\ImageManager\Services;

final class TagService
{
    public function extractTags(string $prompt): array
    {
        $parts = preg_split('/[\,;]+/', strtolower(trim($prompt)));
        $tags = [];
        $seen = [];
        foreach ($parts as $part) {
            $tag = trim($part);
            $tag = preg_replace('/\s+/', '_', $tag);
            $tag = preg_replace('/[^a-z0-9_]/', '', $tag);
            if ($tag && strlen($tag) > 2 && strlen($tag) < 100 && !isset($seen[$tag])) {
                $tags[] = $tag;
                $seen[$tag] = true;
            }
        }
        return array_slice($tags, 0, 50);
    }
}
