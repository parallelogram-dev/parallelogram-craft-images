<?php

declare(strict_types=1);

namespace parallelogram\images\test\Unit\craft;

use craft\elements\Asset;
use craft\events\ModelEvent;
use craft\queue\JobInterface;
use parallelogram\images\craft\ArrivalHandler;
use parallelogram\images\craft\AssetSource;
use parallelogram\images\craft\NewFile;
use parallelogram\images\jobs\RemoveStaleVariantsJob;
use parallelogram\images\jobs\WarmAssetJob;
use parallelogram\images\models\Settings;
use parallelogram\images\test\Trait\StubsAssetsTrait;
use parallelogram\images\variants\Dimensions;
use parallelogram\images\variants\FocalPoint;
use parallelogram\images\variants\SourceImage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

use function array_map;

/**
 * @internal
 */
#[CoversClass(ArrivalHandler::class)]
#[UsesClass(AssetSource::class)]
#[UsesClass(Dimensions::class)]
#[UsesClass(FocalPoint::class)]
#[UsesClass(NewFile::class)]
#[UsesClass(Settings::class)]
#[UsesClass(SourceImage::class)]
#[Group('unit')]
final class ArrivalHandlerTest extends TestCase
{
    use StubsAssetsTrait;

    private const string WARM = WarmAssetJob::class;

    private const string STALE = RemoveStaleVariantsJob::class;

    /**
     * @return array<string, array{bool, bool, string, string, list<string>}>
     */
    public static function saveProvider(): array
    {
        return [
            'new upload, warming on'       => [true, true, Asset::SCENARIO_CREATE, 'harbour.jpg', [self::WARM]],
            'new upload, warming off'      => [true, false, Asset::SCENARIO_CREATE, 'harbour.jpg', []],
            'replaced file, warming on'    => [
                false,
                true,
                Asset::SCENARIO_REPLACE,
                'harbour.jpg',
                [self::STALE, self::WARM],
            ],
            'replaced file, warming off'   => [false, false, Asset::SCENARIO_REPLACE, 'harbour.jpg', [self::STALE]],
            'edit that keeps the file'     => [false, true, Asset::SCENARIO_DEFAULT, 'harbour.jpg', []],
            'new file that is not resized' => [true, true, Asset::SCENARIO_CREATE, 'logo.svg', []],
            'replaced file not resized'    => [false, true, Asset::SCENARIO_REPLACE, 'logo.svg', []],
        ];
    }

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function settingsProvider(): array
    {
        $configured = ['variantFilesystem' => 'variants', 'variantPrefix' => 'asset/variant'];

        return [
            'on and configured'  => [$configured + ['warmOnUpload' => true], true],
            'on, not configured' => [['warmOnUpload' => true], false],
            'configured, off'    => [$configured, false],
        ];
    }

    /**
     * @param array<string, mixed> $settings
     */
    #[DataProvider('settingsProvider')]
    #[Test]
    public function makesVariantsOnUploadOnlyWhenTurnedOnAndConfigured(array $settings, bool $warms): void
    {
        $pushed = [];

        ArrivalHandler::forSettings(new Settings($settings), static function (JobInterface $job) use (&$pushed): void {
            $pushed[] = $job;
        })->handle($this->assetWithId(7, Asset::SCENARIO_CREATE), new ModelEvent(['isNew' => true]));

        static::assertSame($warms, [] !== $pushed);
    }

    #[Test]
    public function queuesJobsForTheSavedAsset(): void
    {
        $pushed = [];

        (new ArrivalHandler(static function (JobInterface $job) use (&$pushed): void {
            $pushed[] = $job;
        }, true))->handle($this->assetWithId(7, Asset::SCENARIO_REPLACE), new ModelEvent(['isNew' => false]));

        static::assertSame(
            [7, 7],
            array_map(static fn(JobInterface $job): int => $job instanceof WarmAssetJob
                || $job instanceof RemoveStaleVariantsJob
                    ? $job->assetId
                    : 0, $pushed),
        );
    }

    #[Test]
    public function queuesNothingForAnAssetThatIsNotSavedYet(): void
    {
        $pushed = [];

        (new ArrivalHandler(static function (JobInterface $job) use (&$pushed): void {
            $pushed[] = $job;
        }, true))->handle($this->assetWithId(null, Asset::SCENARIO_CREATE), new ModelEvent(['isNew' => true]));

        static::assertSame([], $pushed);
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('saveProvider')]
    #[Test]
    public function queuesTheJobsASaveNeeds(
        bool $isNew,
        bool $warmOnUpload,
        string $scenario,
        string $filename,
        array $expected,
    ): void {
        $pushed = [];
        $asset  = $this->assetWithId(7, $scenario, $filename);

        (new ArrivalHandler(static function (JobInterface $job) use (&$pushed): void {
            $pushed[] = $job;
        }, $warmOnUpload))->handle($asset, new ModelEvent(['isNew' => $isNew]));

        static::assertSame($expected, array_map(static fn(JobInterface $job): string => $job::class, $pushed));
    }

    private function assetWithId(?int $id, string $scenario, string $filename = 'harbour.jpg'): Asset
    {
        $asset     = $this->stubAsset(['filename' => $filename, 'scenario' => $scenario]);
        $asset->id = $id;

        return $asset;
    }
}
