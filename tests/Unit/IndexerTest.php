<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use AI\ImageManager\Indexer;

final class IndexerTest extends TestCase
{
    private Indexer $indexer;

    protected function setUp(): void
    {
        $this->indexer = new Indexer();
    }

    // ---- parseA1111Parameters Tests ----

    public function testParseA1111ParametersFull(): void
    {
        $data = "Prompt: a beautiful sunset, golden hour\nNegative prompt: ugly, blurry\nModel: sd_xl_base_v1\nSteps: 30\nCFG scale: 7.5\nSampler: DPM++ 2M Karras\nSeed: 12345678";
        $result = $this->indexer->parseA1111Parameters($data);

        $this->assertStringContainsString('beautiful sunset', $result['prompt']);
        $this->assertStringContainsString('ugly', $result['negative_prompt']);
        $this->assertStringContainsString('sd_xl_base_v1', $result['model']);
        $this->assertEquals(30, $result['steps']);
        $this->assertEquals(7.5, $result['cfg_scale']);
        $this->assertStringContainsString('DPM++', $result['sampler']);
        $this->assertEquals(12345678, $result['seed']);
    }

    public function testParseA1111ParametersCheckpointAlias(): void
    {
        $data = "Prompt: test\nCheckpoint: my_model_v2";
        $result = $this->indexer->parseA1111Parameters($data);

        $this->assertStringContainsString('my_model_v2', $result['model']);
    }

    public function testParseA1111ParametersMinimal(): void
    {
        $data = "Prompt: just a prompt";
        $result = $this->indexer->parseA1111Parameters($data);

        $this->assertStringContainsString('just a prompt', $result['prompt']);
        $this->assertNull($result['negative_prompt']);
        $this->assertNull($result['model']);
        $this->assertNull($result['seed']);
    }

    public function testParseA1111ParametersForgeUIFormat(): void
    {
        $data = "loving night, small human boy, very transcendental and big and mature ghost and girl futanari, on side, very lewd cuddle with anal sex, lewd grab, very dreamy pleasure, heavy breath, sexy moan, pushing deeper and deeper, very perverse dream sex, cum in, very intimate and very erotic, semirealistic, super realistic, insane details, ultrarealistic, masterpiece, best quality, amazing quality, very aesthetic, absurdres
Negative prompt: leather, latex, (text:1.1), extra hand, patreon, drawing, sketch, child, wrong number of fingers, gaping anus, anal dildo, bad contour, misaligned, censored
Steps: 20, Sampler: Euler a, Schedule type: Karras, CFG scale: 5.5, Seed: 520649505, Size: 1440x960, Model hash: fa091855ab, Model: loxsFurryLand_v40, Version: f2.0.1v1.10.1-previous-669-gdfdcbab6";
        $result = $this->indexer->parseA1111Parameters($data);

        $this->assertStringContainsString('loving night', $result['prompt']);
        $this->assertStringContainsString('leather', $result['negative_prompt']);
        $this->assertStringContainsString('loxsFurryLand_v40', $result['model']);
        $this->assertEquals(20, $result['steps']);
        $this->assertEquals(5.5, $result['cfg_scale']);
        $this->assertStringContainsString('Euler a', $result['sampler']);
        $this->assertEquals(520649505, $result['seed']);
    }

    public function testParseA1111ParametersEmpty(): void
    {
        $result = $this->indexer->parseA1111Parameters('');
        $this->assertNull($result['prompt']);
        $this->assertNull($result['negative_prompt']);
        $this->assertNull($result['model']);
    }

    // ---- extractTags Tests ----

    public function testExtractTagsBasic(): void
    {
        $tags = $this->indexer->extractTags('beautiful sunset, golden hour, landscape');
        $this->assertContains('beautiful_sunset', $tags);
        $this->assertContains('golden_hour', $tags);
        $this->assertContains('landscape', $tags);
    }

    public function testExtractTagsSemicolon(): void
    {
        $tags = $this->indexer->extractTags('portrait; fantasy; dragon');
        $this->assertContains('portrait', $tags);
        $this->assertContains('fantasy', $tags);
        $this->assertContains('dragon', $tags);
    }

    public function testExtractTagsShortWordsFiltered(): void
    {
        $tags = $this->indexer->extractTags('a, an, of, dragon, cat');
        $this->assertNotContains('a', $tags);
        $this->assertNotContains('an', $tags);
        $this->assertNotContains('of', $tags);
        $this->assertContains('dragon', $tags);
        $this->assertContains('cat', $tags);
    }

    public function testExtractTagsCaseInsensitive(): void
    {
        $tags = $this->indexer->extractTags('Beautiful SUNSET, Golden Hour');
        $this->assertContains('beautiful_sunset', $tags);
        $this->assertContains('golden_hour', $tags);
    }

    public function testExtractTagsLimit50(): void
    {
        $longPrompt = implode(', ', range('a', 'z')) . ', ' . implode(', ', range(10, 100));
        $tags = $this->indexer->extractTags($longPrompt);
        $this->assertLessThanOrEqual(50, count($tags));
    }

    public function testExtractTagsSpecialChars(): void
    {
        $tags = $this->indexer->extractTags('blue&red, fire@ball, test#123');
        $this->assertContains('bluered', $tags);
        $this->assertContains('fireball', $tags);
        $this->assertContains('test123', $tags);
    }

    // ---- loadPatternList Tests ----

    public function testLoadPatternList(): void
    {
        $patterns = $this->indexer->loadPatternList(__DIR__ . '/../../nsfw_patterns.txt');
        $this->assertIsArray($patterns);
        $this->assertNotEmpty($patterns);
    }

    // ---- checkNsfw Tests (uses data.json) ----

    public function testCheckNsfwCleanPrompt(): void
    {
        $categories = [
            'adult' => ['nude', 'naked'],
            'violence' => ['blood', 'gore'],
        ];
        $result = $this->indexer->checkNsfw('a beautiful landscape painting', $categories, []);
        $this->assertFalse($result['flag']);
    }

    public function testCheckNsfwAdultMatch(): void
    {
        $categories = [
            'adult' => ['nude', 'naked'],
            'violence' => ['blood', 'gore'],
        ];
        $result = $this->indexer->checkNsfw('a nude portrait', $categories, []);
        $this->assertTrue($result['flag']);
        $this->assertGreaterThan(0, $result['score']);
    }

    public function testCheckNsfwAllowlist(): void
    {
        $categories = [
            'adult' => ['nude', 'naked'],
        ];
        $allowlist = ['portrait', 'art'];
        $result = $this->indexer->checkNsfw('a nude portrait art', $categories, $allowlist);
        $this->assertFalse($result['flag']);
    }

    public function testCheckNsfwAdvancedSensitivity(): void
    {
        $categories = [
            'violence' => ['blood', 'gore', 'violent'],
        ];
        $result = $this->indexer->checkNsfw('a bloody scene', $categories, [], 'advanced');
        $this->assertFalse($result['flag']);

        $result2 = $this->indexer->checkNsfw('a bloody gore scene', $categories, [], 'advanced');
        $this->assertTrue($result2['flag']);
    }

    public function testCheckNsfwSimpleSensitivity(): void
    {
        $categories = [
            'violence' => ['blood', 'gore'],
        ];
        $result = $this->indexer->checkNsfw('a bloody scene', $categories, [], 'simple');
        $this->assertTrue($result['flag']);
    }

    public function testCheckNsfwScore(): void
    {
        $categories = [
            'adult' => ['nude', 'naked'],
            'violence' => ['blood', 'gore'],
        ];
        $result = $this->indexer->checkNsfw('nude bloody gore scene', $categories, []);
        $this->assertEquals(3, $result['score']);
    }
}
