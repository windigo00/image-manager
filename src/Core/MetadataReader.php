<?php

declare(strict_types=1);

namespace AI\ImageManager\Core;

class MetadataReader
{
    public function read(string $filePath, callable $sanitizeFn): array
    {
        $meta = [
            "prompt"         => "",
            "negative_prompt" => "",
            "model"          => "",
            "seed"           => null,
            "steps"          => null,
            "cfg_scale"      => null,
            "sampler"        => "",
            "width"          => null,
            "height"         => null,
        ];

        if (!file_exists($filePath)) {
            return $meta;
        }

        $dims = @getimagesize($filePath);
        if ($dims) {
            $meta["width"]  = (int)$dims[0];
            $meta["height"] = (int)$dims[1];
        }

        $exif = @exif_read_data($filePath);
        if ($exif && isset($exif["UserComment"])) {
            $comment = $exif["UserComment"];
            if (strpos($comment, "UTF-8") === 0) {
                $comment = substr($comment, 5);
            } elseif (strpos($comment, "Unicode") === 0) {
                $comment = mb_convert_encoding(substr($comment, 7), "UTF-8", "UTF-16LE");
            }
            $comment = $sanitizeFn($comment);
            $this->parseTextMetadata($comment, $meta);
        }

        if (strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) === "png") {
            $chunkMeta = $this->readPngChunks($filePath);
            if ($chunkMeta) {
                foreach ($chunkMeta as $k => $v) {
                    $chunkMeta[$k] = $sanitizeFn((string)$v);
                }
                $this->mergeChunkMetadata($chunkMeta, $meta);
            }
        }

        return $temp_meta = $meta; // Just to be safe.
    }

    private function parseTextMetadata(string $text, array &$meta): void
    {
        $lines = explode("\n", trim($text));
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;

            if (preg_match("/^Prompt:\s*(.+)$/i", $line, $m)) {
                $meta["prompt"] = trim($m[1]);
                continue;
            }
            if (preg_match("/^Negative prompt:\s*(.+)$/i", $line, $m)) {
                $meta["negative_prompt"] = trim($m[1]);
                continue;
            }
            if (preg_match("/Steps:\s*(\d+)/i", $line, $m)) {
                $meta["steps"] = (int)$m[1];
            }
            if (preg_match("/Sampler:\s*([^,\n]+)/i", $line, $m)) {
                $meta["sampler"] = trim($m[1]);
            }
            if (preg_match("/CFG scale:\s*([\d.]+)/i", $line, $m)) {
                $meta["cfg_scale"] = (float)$m[1];
            }
            if (preg_match("/Seed:\s*(\d+)/i", $line, $m)) {
                $meta["seed"] = (int)$m[1];
            }
            if (preg_match("/Model:\s*([^,\n]+)/i", $line, $m)) {
                $meta["model"] = trim($m[1]);
            }
            if ($meta["prompt"] === "" && $line !== "" && !preg_match("/^(Negative\s+prompt|Steps|Sampler|CFG|Seed|Model)/i", $line)) {
                $meta["prompt"] = $line;
            }
        }
    }

    private function readPngChunks(string $filePath): ?array
    {
        $fh = @fopen($filePath, "rb");
        if (!$fh) return null;

        if (fread($fh, 8) === false) { fclose($fh); return null; }

        $results = [];
        while (!feof($fh)) {
            $header = fread($fh, 8);
            if (strlen($header) < 8) break;

            $lenArr = unpack("Nlen", substr($header, 0, 4));
            $length = $lenArr["len"] ?? null;
            if ($length === null) break;
            $chunkType = substr($header, 4, 4);

            if ($chunkType === "tEXt" || $chunkType === "iTXt") {
                $data = fread($fh, $length);
                $nullPos = strpos($data, "\0");
                if ($nullPos !== false) {
                    $keyword = substr($data, 0, $nullPos);
                    $value = substr($data, $nullPos + 1);
                    $results[$keyword] = $value;
                }
            } elseif ($chunkType === "zTXt") {
                $data = fread($fh, $length);
                $nullPos = strpos($data, "\0");
                if ($nullPos !== false) {
                    $chunk_keyword = substr($data, 0, $nullPos);
                    $compressed = substr($data, $nullPos + 2);
                    $value = @gzuncompress($compressed);
                    if ($value !== false) {
                        $results[$chunk_keyword] = $value;
                    }
                }
            } else {
                fseek($fh, $length + 4, SEEK_CUR);
                continue;
            }
            fseek($fh, 4, SEEK_CUR);
        }

        fclose($fh);
        return $results ?: null;
    }

    private function mergeChunkMetadata(array $chunks, array &$meta): void
    {
        $lowerChunks = array_change_key_case($chunks, CASE_LOWER);
        
        $lookup = function (array $keys) use ($lowerChunks) {
            foreach ($keys as $key) {
                if (isset($lowerChunks[strtolower($key)])) {
                    return $lowerChunks[strtolower($key)];
                }
            }
            return null;
        };

        $paramsVal = $lookup(["Parameters"]);
        if ($paramsVal !== null) {
            $this->parseTextMetadata((string)$paramsVal, $meta);
        }

        if ($meta["negative_prompt"] === "") {
            $val = $lookup(["Negative prompt", "NegativePrompt", "negative-prompt"]);
            if ($val !== null) $meta["negative_prompt"] = (string)$val;
        }

        if ($meta["model"] === "") {
            $val = $lookup(["Model", "model", "model_name", "Model hash", "sd_model", "ai_model"]);
            if ($val !== null) $meta["model"] = (string)$val;
        }

        if ($meta["seed"] === null) {
            $val = $lookup(["Seed", "seed", "seed_used"]);
            if ($val !== null) $meta["seed"] = (int)$val;
        }

        if ($meta["steps"] === null) {
            $val = $lookup(["Steps", "steps", "inference_steps"]);
            if ($val !== null) $meta["steps"] = (int)$val;
        }

        if ($meta["cfg_scale"] === null) {
            $val = $lookup(["CFG scale", "cfg_scale", "guidance"]);
            if ($val !== null) $meta["cfg_scale"] = (float)$val;
        }

        if ($meta["sampler"] === "") {
            $val = $lookup(["Sampler", "sampler", "scheduler"]);
            if ($val !== null) $meta["sampler"] = (string)$val;
        }

        if ($meta["prompt"] === "") {
            $promptKeys = array_diff(["Prompt", "Description", "Comment", "subject", "ai_prompt", "generative-ai-prompt"], ["Parameters"]);
            $val = $lookup($promptKeys);
            if ($val !== null) $meta["prompt"] = (string)$val;
        }
    }
}
