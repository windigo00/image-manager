<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class CLITest extends TestCase
{
    protected function setUp(): void
    {
        // Load config constants (avoid DB connection)
        if (!defined('PROMPT_KEYS')) {
            define('PROMPT_KEYS', ['Parameters', 'Prompt', 'Description', 'Comment', 'subject', 'ai_prompt', 'generative-ai-prompt']);
            define('NEGPROMPT_KEYS', ['Negative prompt', 'NegativePrompt', 'negative-prompt']);
            define('MODEL_KEYS', ['Model', 'model', 'model_name', 'Model hash', 'sd_model', 'ai_model']);
            define('SEED_KEYS', ['Seed', 'seed', 'seed_used']);
            define('STEPS_KEYS', ['Steps', 'steps', 'inference_steps']);
            define('CFG_KEYS', ['CFG scale', 'cfg_scale', 'guidance']);
            define('SAMPLER_KEYS', ['Sampler', 'sampler', 'scheduler']);
            define('NSFW_THRESHOLD', 1);
        }
        require_once __DIR__ . '/../../index_cli.php';
    }

    public function testReadPngTextChunksForgeUI(): void
    {
        $filePath = __DIR__ . '/../source_images/2026-04-10/00014-520649505.png';
        if (!file_exists($filePath)) {
            $this->markTestSkipped('Test image not found');
        }

        $chunks = \readPngTextChunks($filePath);
        $this->assertIsArray($chunks);
        $this->assertArrayHasKey('parameters', $chunks);
        $this->assertStringContainsString('loving night', $chunks['parameters']);
    }

    public function testMergeChunkMetaForgeUI(): void
    {
        $filePath = __DIR__ . '/../source_images/2026-04-10/00014-520649505.png';
        if (!file_exists($filePath)) {
            $this->markTestSkipped('Test image not found');
        }

        $chunks = \readPngTextChunks($filePath);
        $meta = [
            'prompt' => '',
            'negative_prompt' => '',
            'model' => '',
            'seed' => null,
            'steps' => null,
            'cfg_scale' => null,
            'sampler' => '',
        ];

        \mergeChunkMeta($chunks, $meta);

        $this->assertStringContainsString('loving night', $meta['prompt']);
        $this->assertStringContainsString('leather', $meta['negative_prompt']);
        $this->assertStringContainsString('loxsFurryLand_v40', $meta['model']);
        $this->assertEquals(20, $meta['steps']);
        $this->assertEquals(5.5, $meta['cfg_scale']);
        $this->assertStringContainsString('Euler a', $meta['sampler']);
        $this->assertEquals(520649505, $meta['seed']);
    }

    public function testExtractPromptFromTextForgeUI(): void
    {
        $text = "loving night, small human boy, very transcendental
    Negative prompt: leather, latex, (text:1.1), extra hand
    Steps: 20, Sampler: Euler a, Schedule type: Karras, CFG scale: 5.5, Seed: 520649505, Size: 1440x960, Model hash: fa091855ab, Model: loxsFurryLand_v40, Version: f2.0.1v1.10.1";

        $meta = [
            'prompt' => '',
            'negative_prompt' => '',
            'model' => '',
            'seed' => null,
            'steps' => null,
            'cfg_scale' => null,
            'sampler' => '',
        ];

        \extractPromptFromText($text, $meta);

        $this->assertStringContainsString('loving night', $meta['prompt']);
        $this->assertStringContainsString('leather', $meta['negative_prompt']);
        $this->assertStringContainsString('loxsFurryLand_v40', $meta['model']);
        $this->assertEquals(20, $meta['steps']);
        $this->assertEquals(5.5, $meta['cfg_scale']);
        $this->assertStringContainsString('Euler a', $meta['sampler']);
        $this->assertEquals(520649505, $meta['seed']);
    }

    public function testExtractPromptFromTextVanillaA1111(): void
    {
        $text = "Prompt: a beautiful sunset, golden hour
    Negative prompt: ugly, blurry
    Model: sd_xl_base_v1
    Steps: 30
    CFG scale: 7.5
    Sampler: DPM++ 2M Karras
    Seed: 12345678";

        $meta = [
            'prompt' => '',
            'negative_prompt' => '',
            'model' => '',
            'seed' => null,
            'steps' => null,
            'cfg_scale' => null,
            'sampler' => '',
        ];

        \extractPromptFromText($text, $meta);

        $this->assertStringContainsString('beautiful sunset', $meta['prompt']);
        $this->assertStringContainsString('ugly', $meta['negative_prompt']);
        $this->assertStringContainsString('sd_xl_base_v1', $meta['model']);
        $this->assertEquals(30, $meta['steps']);
        $this->assertEquals(7.5, $meta['cfg_scale']);
        $this->assertStringContainsString('DPM++', $meta['sampler']);
        $this->assertEquals(12345678, $meta['seed']);
    }
}
