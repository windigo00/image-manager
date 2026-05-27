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
        foreach ($lines as $i => $line) {
            // Prompt label (vanilla A1111 format)
            if (stripos($line, 'Prompt:') === 0) {
                $result['prompt'] = trim(substr($line, 7));
                continue;
            }

            // Negative prompt
            if (stripos($line, 'Negative prompt:') === 0) {
                $result['negative_prompt'] = trim(substr($line, 16));
                continue;
            }

            // ForgeUI: comma-separated metadata line
            // e.g. "Steps: 20, Sampler: Euler a, CFG scale: 5.5, Seed: 123, Model: foo"
            $pos = stripos($line, 'Steps:');
            if ($pos !== false) {
                $rest = substr($line, $pos + 6);
                $result['steps'] = intval(trim(strtok($rest, ',')));
            }
            $pos = stripos($line, 'CFG scale:');
            if ($pos !== false) {
                $rest = substr($line, $pos + 10);
                $result['cfg_scale'] = floatval(trim(strtok($rest, ',')));
            }
            $pos = stripos($line, 'Sampler:');
            if ($pos !== false) {
                $rest = substr($line, $pos + 8);
                $result['sampler'] = trim(strtok($rest, ','));
            }
            $pos = stripos($line, 'Seed:');
            if ($pos !== false) {
                $rest = substr($line, $pos + 5);
                $result['seed'] = intval(trim(strtok($rest, ',')));
            }
            $pos = stripos($line, 'Model:');
            if ($pos !== false) {
                $rest = substr($line, $pos + 6);
                $result['model'] = trim(strtok($rest, ','));
            }
            $pos = stripos($line, 'Checkpoint:');
            if ($pos !== false && $result['model'] === null) {
                $rest = substr($line, $pos + 11);
                $result['model'] = trim(strtok($rest, ','));
            }

            // Fallback: first unlabeled line is the prompt (ForgeUI format)
            if ($result['prompt'] === null && trim($line) !== ''
                && stripos($line, 'Negative prompt:') !== 0) {
                $result['prompt'] = trim($line);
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
