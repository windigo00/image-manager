<?php
declare(strict_types=1);

namespace AI\ImageManager\Core;

use AI\ImageManager\Services\ConfigurationService;
use Exception;

class MetadataReader
{
    public function __construct(
        private ConfigurationService $config,
    )
    {
    }

    public function read(string $filePath): array
    {
        $meta = [
            "prompt"          => "",
            "negative_prompt" => "",
            "model"           => "",
            "seed"            => null,
            "steps"           => null,
            "cfg"             => null,
            "sampler"         => "",
            "width"           => null,
            "height"          => null,
        ];

        if (!file_exists($filePath)) {
            return $meta;
        }

        $dims = @getimagesize($filePath);
        if ($dims) {
            $meta["width"]  = (int)$dims[0];
            $meta["height"] = (int)$dims[1];
        }

        if (strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) === "png") {
            $chunks = $this->readPngChunks($filePath) ?? [];
            if (count($chunks) > 0 && isset($chunks['tEXt']) && is_array($chunks['tEXt'])) {
                foreach($chunks['tEXt'] as $val) {
                    if (isset($val['keyword']) && $val['keyword'] === 'parameters' && isset($val['text'])) {
                        $this->extractPromptFromText($val['text'], $meta);
                    }
                }
            }
        }

        return $meta;
    }

    private function readPngChunks(string $filePath): ?array
    {
        $handle = fopen($filePath, 'rb');
        if (!$handle) {
            return null;
        }

        $header = fread($handle, 8);

        // Verify standard PNG signature
        if ($header !== "\x89PNG\r\n\x1a\n") {
            throw new Exception("Not a valid PNG file.");
        }

        $results = [];

        // Loop through the file chunk by chunk
        while (!feof($handle)) {
            $lengthData = fread($handle, 4);
            if (strlen($lengthData) < 4) break;

            // Unpack chunk length (32-bit big-endian integer)
            $length = unpack('N', $lengthData)[1];
            $type = fread($handle, 4);
            $data = $length > 0 ? fread($handle, $length) : '';
            $crc = fread($handle, 4); // Skip CRC check bytes

            // Process standard text chunks
            if ($type === 'tEXt') {
                // Format: Keyword (1-79 bytes) + Null Byte + Text
                $parts = explode("\0", $data, 2);
                $results['tEXt'][] = [
                    'keyword' => $parts[0] ?? 'Unknown',
                    'text'    => $parts[1] ?? ''
                ];
            }
            elseif ($type === 'zTXt') {
                // Format: Keyword + Null Byte + Compression Method (1 byte) + Compressed Text
                $parts = explode("\0", $data, 2);
                $keyword = $parts[0];
                if (isset($parts[1]) && strlen($parts[1]) > 1) {
                    $compressedText = substr($parts[1], 1); // Skip compression method byte
                    $text = @gzuncompress($compressedText);
                    $results['zTXt'][] = [
                        'keyword' => $keyword,
                        'text'    => $text ? $text : '[Decompression Failed]'
                    ];
                }
            }
            elseif ($type === 'iTXt') {
                // Format: Keyword + Null Byte + Compression Flag + Compression Method + Language + Translated Keyword + Text
                $parts = explode("\0", $data, 2);
                $keyword = $parts[0];
                // Look for actual text content within the remainder of the block
                if (isset($parts[1]) && strlen($parts[1]) > 3) {
                    $compFlag = ord($parts[1][0]);
                    // Fine-tune index to locate text after language tags
                    $subParts = explode("\0", substr($parts[1], 3), 3);
                    $rawText = end($subParts);

                    if ($compFlag === 1) {
                        $text = @gzuncompress($rawText);
                    } else {
                        $text = $rawText;
                    }
                    $results['iTXt'][] = [
                        'keyword' => $keyword,
                        'text'    => $text ? $text : $rawText
                    ];
                }
            }
            // Look for printable ASCII strings inside any custom or unhandled chunks
            else if ($type !== 'IDAT' && $type !== 'IHDR' && $type !== 'IEND') {
                // Filters out binary garbage, keeps readable string blocks
                preg_match_all('/[\x20-\x7E]{4,}/', $data, $matches);
                if (!empty($matches[0])) {
                    $results['custom_chunk_' . $type][] = $matches[0];
                }
            }
        }
        fclose($handle);
        return $results ?: null;
    }

    private function extractPromptFromText(string $text, array &$meta): void
    {
        $lines = explode("\n", trim($text));
        $promptLines = []; // bucket to gather prompt lines into
        // we are boing from the end
        while (count($lines) > 0) {
            $line = array_pop($lines);
            if (preg_match('#Negative prompt: (?<neg>.+)#', $line, $m)) {
                $promptLines[] = $m['neg'];
                $meta['negative_prompt'] = implode("\n", array_reverse($promptLines));
                $promptLines = [];
                continue;
            }
            elseif (preg_match_all('#'
                . 'Steps: (?<steps>\d+), '
                . 'Sampler: (?<sampler>[^,]+), '
                . 'Schedule type: (?<scheduler>[^,]+), '
                . 'CFG scale: (?<cfg>[^,]+), '
                . 'Seed: (?<seed>[^,]+), '
                . 'Size: (?<size>[^,]+), '
                . 'Model hash: (?<hash>[^,]+), '
                . 'Model: (?<model>[^,]+), '
                . '#', $line, $m, PREG_UNMATCHED_AS_NULL)
            ) {
                foreach ($m as $k => $v) {
                    if (is_string($k)) {
                        foreach($v as $val) {
                            if ($val === null) {
                                continue;
                            }
                            $meta[$k] = $val;
                        }
                    }
                }
                continue;
            }
            elseif (count($lines) === 0) { // first line of the prompt
                $promptLines[] = $line;
                $meta['prompt'] = implode("\n", array_reverse($promptLines));
                $promptLines = [];
                continue;
            }
            else {
                $promptLines[] = $line;
            }
        }
    }
}
