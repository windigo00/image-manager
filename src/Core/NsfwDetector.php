<?php

declare(strict_types=1);

namespace AI\ImageManager\Core;

use AI\ImageManager\Services\ConfigurationService;

final class NsfwDetector
{
    /**
     * Regex patterns to flag content.
     *
     * @var array<string>
     */
    private array $patterns;

    /**
     * Patterns that, if matched, indicate safe content.
     *
     * @var array<string>
     */
    private array $allowlist;

    public function __construct(
        private ConfigurationService $config,
    ) {
        $this->patterns = $this->loadList($this->config->getNsfwPatternsFile());
        $this->allowlist = $this->loadList($this->config->getNsfwAllowlistFile());
    }

    /**
     * Classifies text as NSFW or not based on patterns and allowlist.
     *
     * @param string $prompt The image prompt.
     * @param string $negativePrompt The negative prompt.
     * @return array{flag: bool, score: int, reason: ?string}
     */
    public function classify(string $prompt, string $negativePrompt): array
    {
        $combined = strtolower($prompt . " " . $negativePrompt);

        // 1. Check Allowlist first (if it matches, it's definitely NOT NSFW)
        foreach ($this->allowlist as $pattern) {
            if (preg_match("/{$pattern}/i", $combined)) {
                return [
                    "flag" => false,
                    "score" => 0,
                    "reason" => null
                ];
            }
        }

        // 2. Check NSFW patterns
        $score = 0;
        $matchedReason = null;

        foreach ($this->patterns as $pattern) {
            if (preg_match("/{$pattern}/i", $combined)) {
                $score++;
                if ($matchedReason === null) {
                    $matchedReason = $pattern;
                }
                // We can stop at the first match to keep it efficient, or continue for score.
                // The original code had a break here but commented about a threshold.
                // I'll implement it such that it continues to find more matches if we want a score,
                // but breaks after one for simple flag detection as per original logic.
            }
        }

        return [
            "flag" => $score >= 1,
            "score" => $score,
            "reason" => $matchedReason
        ];
    }

    /**
     * @return array<string>
     */
    private function loadList(string $listName): array
    {
        $patterns = [];
        if (!file_exists($listName)) {
            return $patterns;
        }
        foreach (file($listName, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            $patterns[] = $line;
        }
        return $patterns;
    }
}
