<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use AI\ImageManager\Core\MetadataReader;
use AI\ImageManager\Services\ConfigurationService;

final class MetadataReaderTest extends TestCase
{
    protected function setUp(): void
    {
    }

    /**
     * @param array $expectedMeta
     *
     * @dataProvider providePrompts
     */
    public function testRead(string $fileName, array $expectedMeta): void
    {
        $result = (new MetadataReader(ConfigurationService::getInstance()))->read($fileName);
        self::assertEquals($expectedMeta, $result);
    }

    public static function providePrompts(): array
    {
        return [
            'full prompt' => [
                __DIR__ . '/../source_images/2026-04-10/00014-520649505.png',
                [
                    'prompt' => 'loving night, small human boy, very transcendental and big and mature ghost and girl futanari, on side, very lewd cuddle with anal sex, lewd grab, very dreamy pleasure, heavy breath, sexy moan, pushing deeper and deeper, very perverse dream sex, cum in, very intimate and very erotic, semirealistic, super realistic, insane details, ultrarealistic, masterpiece, best quality, amazing quality, very aesthetic, absurdres',
                    'negative_prompt' => 'leather, latex, (text:1.1), extra hand, patreon, drawing, sketch, child, wrong number of fingers, gaping anus, anal dildo, bad contour, misaligned, censored',
                    'model' => 'loxsFurryLand_v40',
                    'seed' => '520649505',
                    'steps' => '20',
                    'cfg' => '5.5',
                    'sampler' => 'Euler a',
                    'width' => 1440,
                    'height' => 960,
                    'scheduler' => 'Karras',
                    'size' => '1440x960',
                    'hash' => 'fa091855ab',
                ],
            ],
            'no prompt' => [
                __DIR__ . '/../source_images/2026-05-30/00049-300464650.png',
                [
                    'prompt' => '',
                    'negative_prompt' => '',
                    'model' => 'poxIllust_poxIllustV32',
                    'seed' => '300464650',
                    'steps' => '9',
                    'cfg' => '3.1',
                    'sampler' => 'DPM++ 2M SDE',
                    'width' => 352,
                    'height' => 352,
                    'scheduler' => 'Karras',
                    'size' => '352x352',
                    'hash' => '829f5aee13',
                ],
            ],
            'only negative prompt' => [
                __DIR__ . '/../source_images/2026-05-30/00050-4146996316.png',
                [
                    'prompt' => '',
                    'negative_prompt' => 'test neg,',
                    'model' => 'poxIllust_poxIllustV32',
                    'seed' => '4146996316',
                    'steps' => '9',
                    'cfg' => '3.1',
                    'sampler' => 'DPM++ 2M SDE',
                    'width' => 352,
                    'height' => 352,
                    'scheduler' => 'Karras',
                    'size' => '352x352',
                    'hash' => '829f5aee13',
                ],
            ],
            'only multiline negative prompt' => [
                __DIR__ . '/../source_images/2026-05-30/00051-725597706.png',
                [
                    'prompt' => '',
                    'negative_prompt' => 'test neg, ' . '
sdffds
sdffsd',
                    'model' => 'poxIllust_poxIllustV32',
                    'seed' => '725597706',
                    'steps' => '9',
                    'cfg' => '3.1',
                    'sampler' => 'DPM++ 2M SDE',
                    'width' => 352,
                    'height' => 352,
                    'scheduler' => 'Karras',
                    'size' => '352x352',
                    'hash' => '829f5aee13',
                ],
            ],
            'multiline prompts' => [
                __DIR__ . '/../source_images/2026-05-30/00052-385382801.png',
                [
                    'prompt' => 'line 1
line 2
line 3',
                    'negative_prompt' => 'test neg line 1, ' . '
test neg line 2
test neg line 3',
                    'model' => 'poxIllust_poxIllustV32',
                    'seed' => '385382801',
                    'steps' => '9',
                    'cfg' => '3.1',
                    'sampler' => 'DPM++ 2M SDE',
                    'width' => 352,
                    'height' => 352,
                    'scheduler' => 'Karras',
                    'size' => '352x352',
                    'hash' => '829f5aee13',
                ],
            ],
            'full data' => [
                __DIR__ . '/../source_images/2026-04-10/00015-1172798162.png',
                [
                    'prompt' => 'loving night, small human boy, very transcendental and big and mature ghost and girl futanari, on side, very lewd cuddle with anal sex, lewd grab, very dreamy pleasure, heavy breath, sexy moan, pushing deeper and deeper, very perverse dream sex, cum in, very intimate and very erotic, semirealistic, super realistic, insane details, ultrarealistic, masterpiece, best quality, amazing quality, very aesthetic, absurdres',
                    'negative_prompt' => 'leather, latex, (text:1.1), extra hand, patreon, drawing, sketch, child, wrong number of fingers, gaping anus, anal dildo, bad contour, misaligned, censored',
                    'model' => 'loxsFurryLand_v40',
                    'seed' => '1172798162',
                    'steps' => '20',
                    'cfg' => '5.5',
                    'sampler' => 'Euler a',
                    'width' => 1440,
                    'height' => 960,
                    'scheduler' => 'Karras',
                    'size' => '1440x960',
                    'hash' => 'fa091855ab',
                ],
            ],
            'very long prompt' => [
                __DIR__ . '/../source_images/2026-04-11/00000-1244927185.png',
                [
                    'prompt' => '(total and final and very perverse and very funny sex in very lewd heaven:1.5), a small young human boy with anal sex and rough use fetish, a very mature stepmother and big furry futanari, held up, lewd grab, human on furry, is enjoying lewd anal pleasure and extremely rough thrusting, very erotic massive penetration and extreme fucking, looking very ecstatic and overwhelmed, very lewd and intricate, moaning while very full of semen, very lewd nipples dripping milk, dynamic and epic orgasm focus, very divine orgasm, (too much cum:1.6), cum from mouth with bulging stomach, very lewd and very erotic semen and cum fetish, very extreme furry animal sex fetish, transcendental and very naughty and very erotic heavenly ghost porn, very perverse and lewd young male fantasy and rough zoophilia bestiality, very perverse and (uncensored:1.4), very lewd size difference, sex masterpiece, best quality, amazing quality, very aesthetic, absurdres, shaggy fur texture, realistic details, very perverse realistic extreme sex style',
                    'negative_prompt' => 'censored, patreon, drawing, sketch, child, wrong number of fingers, gaping anus, anal dildo, bad contour, misaligned, censored, missing, amputee, black fur',
                    'model' => 'loxsFurryLand_v40',
                    'seed' => '1244927185',
                    'steps' => '20',
                    'cfg' => '5.5',
                    'sampler' => 'Euler a',
                    'width' => 1096,
                    'height' => 1368,
                    'scheduler' => 'Karras',
                    'size' => '1096x1368',
                    'hash' => 'fa091855ab',
                ],
            ],
            'long prompt' => [
                __DIR__ . '/../source_images/2026-04-11/00001-3404745640.png',
                [
                    'prompt' => '(total and final and very perverse and very funny sex in very lewd heaven:1.5), a small young human boy with anal sex and rough use fetish, a very mature stepmother and big furry futanari, held up, lewd grab, human on furry, is enjoying lewd anal pleasure and extremely rough thrusting, very erotic massive penetration and extreme fucking, looking very ecstatic and overwhelmed, very lewd and intricate, moaning while very full of semen, very lewd nipples dripping milk, dynamic and epic orgasm focus, very divine orgasm, (too much cum:1.6), cum from mouth with bulging stomach, very lewd and very erotic semen and cum fetish, very extreme furry animal sex fetish, transcendental and very naughty and very erotic heavenly ghost porn, very perverse and lewd young male fantasy and rough zoophilia bestiality, very perverse and (uncensored:1.4), very lewd size difference, sex masterpiece, best quality, amazing quality, very aesthetic, absurdres, shaggy fur texture, realistic details, very perverse realistic extreme sex style',
                    'negative_prompt' => 'censored, patreon, drawing, sketch, child, wrong number of fingers, gaping anus, anal dildo, bad contour, misaligned, censored, missing, amputee, black fur',
                    'model' => 'loxsFurryLand_v40',
                    'seed' => '3404745640',
                    'steps' => '20',
                    'cfg' => '5.5',
                    'sampler' => 'Euler a',
                    'width' => 1032,
                    'height' => 1368,
                    'scheduler' => 'Karras',
                    'size' => '1032x1368',
                    'hash' => 'fa091855ab',
                ],
            ],
        ];
    }
}
