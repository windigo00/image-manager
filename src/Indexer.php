<?php
namespace AI\ImageManager;

class Indexer
{
    public function loadPatternCategories(string $filePath): array
    {
        $categories = [];
        $currentCategory = 'default';
        $lines = @file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!$lines) {
            return $categories;
        }
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                if (strpos($line, '## ') === 0) {
                    $currentCategory = trim(substr($line, 3));
                }
                continue;
            }
            if (!isset($categories[$currentCategory])) {
                $categories[$currentCategory] = [];
            }
            $categories[$currentCategory][] = $line;
        }
        return $categories;
    }

    public function loadPatternList(string $filePath): array
    {
        $patterns = [];
        $lines = @file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!$lines) {
            return $patterns;
        }
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            $patterns[] = $line;
        }
        return $patterns;
    }

    public function parseA1111Parameters(string $data): array
    {
        $result = [
            'prompt' => null,
            'negative_prompt' => null,
            'model' => null,
            'seed' => null,
            'steps' => null,
            'cfg_scale' => null,
            'sampler' => null,
        ];

        $lines = explode("\n", $data);
        foreach ($lines as $line) {
            if (strpos($line, 'Prompt:') === 0) {
                $result['prompt'] = trim(substr($line, 7));
            } elseif (strpos($line, 'Negative prompt:') === 0) {
                $result['negative_prompt'] = trim(substr($line, 16));
            } elseif (strpos($line, 'Model:') === 0 || strpos($line, 'Checkpoint:') === 0) {
                $prefix = strpos($line, 'Model:') === 0 ? 6 : 11;
                $result['model'] = trim(substr($line, $prefix));
            } elseif (strpos($line, 'Steps:') === 0) {
                $result['steps'] = intval(trim(substr($line, 6)));
            } elseif (strpos($line, 'CFG scale:') === 0) {
                $result['cfg_scale'] = floatval(trim(substr($line, 10)));
            } elseif (strpos($line, 'Sampler:') === 0) {
                $result['sampler'] = trim(substr($line, 8));
            } elseif (strpos($line, 'Seed:') === 0) {
                $result['seed'] = intval(trim(substr($line, 5)));
            }
        }

        return $result;
    }

    public function checkNsfw(string $text, array $patternCategories, array $allowlistPatterns, string $sensitivity = 'simple'): array
    {
        $lowerText = strtolower($text);

        foreach ($allowlistPatterns as $pattern) {
            if (@preg_match('/' . $pattern . '/i', $lowerText)) {
                return ['flag' => false, 'reason' => null, 'score' => 0];
            }
        }

        $categoryHits = [];
        foreach ($patternCategories as $category => $patterns) {
            $hits = 0;
            foreach ($patterns as $pattern) {
                if (@preg_match('/' . $pattern . '/i', $lowerText)) {
                    $hits++;
                }
            }
            if ($hits > 0) {
                $categoryHits[$category] = $hits;
            }
        }

        $totalScore = array_sum($categoryHits);
        $flagged = false;
        $reason = null;

        if ($sensitivity === 'advanced') {
            foreach ($categoryHits as $cat => $count) {
                if ($count >= 2) {
                    $flagged = true;
                    $reason = "$cat ($count matches)";
                    break;
                }
            }
        } else {
            if ($totalScore > 0) {
                $flagged = true;
                $topCat = array_key_first($categoryHits);
                $reason = "$topCat (" . $categoryHits[$topCat] . " matches, $totalScore total)";
            }
        }

        return [
            'flag' => $flagged,
            'reason' => $reason,
            'score' => $totalScore,
        ];
    }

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
