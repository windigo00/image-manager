<?php

declare(strict_types=1);

namespace AI\ImageManager\Core;

class TagExtractor
{
    /**
     * Extracts unique, cleaned tags from a comma-separated string.
     *
     * @param string $prompt The input text (usually the prompt).
     * @return array<string> An array of extracted tags.
     */
    public function extract(string $prompt): array
    {
        if ($prompt === "") {
            return [];
        }

        $raw = array_map('trim', explode(',', strtolower(str_replace("\n", ',', $prompt))));
        $tags = [];

        foreach ($raw as $token) {
            // Remove non-alphanumeric characters except spaces and hyphens
            $token = preg_replace("/[^a-z0-9\s-]/", "", $token);
            $token = trim($token);

            // Filter out very short, very long, or purely numeric tokens
            if (strlen($token) < 2 || strlen($token) > 80 || preg_match("/^\d+$/", $token)) {
                continue;
            }

            $tags[] = $token;
        }

        return array_values(array_unique(array_filter($tags)));
    }
}
