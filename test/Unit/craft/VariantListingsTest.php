<?php

declare(strict_types=1);

namespace parallelogram\images\test\Unit\craft;

use parallelogram\images\craft\VariantListings;
use parallelogram\images\delivery\StorageFailedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use yii\caching\ArrayCache;

/**
 * @internal
 */
#[CoversClass(VariantListings::class)]
#[UsesClass(StorageFailedException::class)]
#[Group('unit')]
final class VariantListingsTest extends TestCase
{
    /**
     * @return list<string>
     * @throws StorageFailedException
     */
    private static function failing(string $folder): array
    {
        throw new StorageFailedException("Couldn't list {$folder}.");
    }

    /**
     * @return list<string>
     */
    private static function fresh(string $folder): array
    {
        return ["{$folder}/new.jpg"];
    }

    /**
     * @return list<string>
     */
    private static function old(string $folder): array
    {
        return ["{$folder}/old.jpg"];
    }

    /**
     * @throws StorageFailedException
     */
    #[Test]
    public function listsAFolderAgainOnceForgotten(): void
    {
        $listings = new VariantListings(new ArrayCache(), 'https://cdn.example.test');
        $listings->remembering('folder', self::old(...));
        $listings->forget('folder');

        static::assertSame(['folder/new.jpg'], $listings->remembering('folder', self::fresh(...)));
    }

    /**
     * @throws StorageFailedException
     */
    #[Test]
    public function remembersWhatAFolderHeld(): void
    {
        $listings = new VariantListings(new ArrayCache(), 'https://cdn.example.test');
        $listings->remembering('folder', self::old(...));

        static::assertSame(['folder/old.jpg'], $listings->remembering('folder', self::fresh(...)));
    }

    /**
     * @throws StorageFailedException
     */
    #[Test]
    public function treatsAFolderThatCouldNotBeListedAsEmptyForAWhile(): void
    {
        $listings = new VariantListings(new ArrayCache(), 'https://cdn.example.test');

        try {
            $listings->remembering('folder', self::failing(...));
            static::fail('The failure should be passed on.');
        } catch (StorageFailedException) {
            static::assertSame([], $listings->remembering('folder', self::fresh(...)));
        }
    }
}
