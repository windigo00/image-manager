<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use AI\ImageManager\Core\MetadataReader;
use AI\ImageManager\Core\NsfwDetector;
use AI\ImageManager\Services\ConfigurationService;

final class NsfwDetectorTest extends TestCase
{
    private MetadataReader $reader;
    private NsfwDetector $classifier;

    protected function setUp(): void
    {
        $this->reader = new MetadataReader(ConfigurationService::getInstance());
        $this->classifier = new NsfwDetector(ConfigurationService::getInstance());
    }

    /**
     * @param array $expectedMeta
     *
     * @dataProvider providePrompts
     */
    public function testClassify(string $fileName, bool $isNsfw, int $nsfwScore): void
    {
        $data = $this->reader->read($fileName);
        $result = $this->classifier->classify($data['prompt'], $data['negative_prompt']);
        self::assertEquals($isNsfw, $result['flag']);
        self::assertEquals($nsfwScore, $result['score']);
    }

    public static function providePrompts(): array
    {
        return [
            'full prompt' => [
                __DIR__ . '/../source_images/2026-04-10/00014-520649505.png',
                true,
                2,
            ],
            'no prompt' => [
                __DIR__ . '/../source_images/2026-05-30/00049-300464650.png',
                false,
                0,
            ],
            'only negative prompt' => [
                __DIR__ . '/../source_images/2026-05-30/00050-4146996316.png',
                false,
                0,
            ],
            'only multiline negative prompt' => [
                __DIR__ . '/../source_images/2026-05-30/00051-725597706.png',
                false,
                0,
            ],
            'multiline prompts' => [
                __DIR__ . '/../source_images/2026-05-30/00052-385382801.png',
                false,
                0,
            ],
            'full data' => [
                __DIR__ . '/../source_images/2026-04-10/00015-1172798162.png',
                true,
                2,
            ],
            'very long prompt' => [
                __DIR__ . '/../source_images/2026-04-11/00000-1244927185.png',
                true,
                5,
            ],
            'long prompt' => [
                __DIR__ . '/../source_images/2026-04-11/00001-3404745640.png',
                true,
                5,
            ],
        ];
    }
}
