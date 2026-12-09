<?php

declare(strict_types=1);

namespace parallelogram\images\test\Unit\craft;

use craft\base\FsInterface;
use craft\errors\FsException;
use craft\models\FsListing;
use Generator;
use parallelogram\images\craft\FsFileLister;
use parallelogram\images\craft\FsVariantStore;
use parallelogram\images\craft\VariantListings;
use parallelogram\images\delivery\StorageFailedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use yii\caching\ArrayCache;

/**
 * @internal
 */
#[CoversClass(FsVariantStore::class)]
#[UsesClass(StorageFailedException::class)]
#[UsesClass(VariantListings::class)]
#[UsesClass(FsFileLister::class)]
#[Group('unit')]
final class FsVariantStoreTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function changeProvider(): array
    {
        return [
            'a variant written'        => ['write', 'asset/variant/uid/new/photo.jpg'],
            'an asset folder removed'  => ['deleteFolder', 'asset/variant/uid'],
            'a variant folder removed' => ['deleteFolder', 'asset/variant/uid/abc'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function failingOperationProvider(): array
    {
        return [
            'exists' => ['fileExists'],
            'read'   => ['read'],
            'write'  => ['write'],
        ];
    }

    /**
     * @return array<string, array{string|null, bool}>
     */
    public static function siteDomainProvider(): array
    {
        return [
            'root-relative'     => ['/media', true],
            'same host'         => ['https://www.example.test/media', true],
            'other host'        => ['https://cdn.example.test', false],
            'protocol-relative' => ['//cdn.example.test', false],
            'no urls'           => [null, false],
            'empty url'         => ['', false],
            'not a url'         => ['http:///', false],
        ];
    }

    /**
     * @throws StorageFailedException
     */
    #[Test]
    public function deletesAFolderOnTheFilesystem(): void
    {
        $fs = $this->createMock(FsInterface::class);
        $fs->expects(static::once())->method('deleteDirectory')->with('asset/variant/abc');

        (new FsVariantStore($fs, onSiteDomain: true))->deleteFolder('asset/variant/abc');
    }

    /**
     * @throws StorageFailedException
     */
    #[Test]
    public function doesNotHaveAVariantStoredUnderAnOldFilename(): void
    {
        $fs = static::createStub(FsInterface::class);
        $fs->method('getFileList')->willReturnCallback($this->listing(...));

        static::assertFalse((new FsVariantStore($fs, onSiteDomain: false))->has('asset/variant/uid/abc/renamed.jpg'));
    }

    #[Test]
    public function encodesEachPathSegmentInUrls(): void
    {
        $store = new FsVariantStore($this->fs('https://cdn.example.test/'), onSiteDomain: false);

        static::assertSame(
            'https://cdn.example.test/asset/variant/Harbour%20Dawn.avif',
            $store->urlFor('asset/variant/Harbour Dawn.avif'),
        );
    }

    /**
     * @throws StorageFailedException
     */
    #[Test]
    public function findsAStoredVariantWithoutACache(): void
    {
        $fs = static::createStub(FsInterface::class);
        $fs->method('getFileList')->willReturnCallback($this->listing(...));

        static::assertTrue((new FsVariantStore($fs, onSiteDomain: false))->has('asset/variant/uid/abc/photo.jpg'));
    }

    #[Test]
    public function hasNoUrlsWhenTheFilesystemHasNone(): void
    {
        static::assertNull((new FsVariantStore($this->fs(null), onSiteDomain: false))->urlFor('a.avif'));
    }

    #[DataProvider('siteDomainProvider')]
    #[Test]
    public function knowsWhetherFilesAreOnTheSitesDomain(?string $rootUrl, bool $expected): void
    {
        static::assertSame(
            $expected,
            FsVariantStore::forFilesystem($this->fs($rootUrl), siteUrl: 'https://www.example.test/')->isOnSiteDomain(),
        );
    }

    /**
     * @throws StorageFailedException
     */
    #[DataProvider('changeProvider')]
    #[Test]
    public function listsAnAssetAgainAfterAChange(string $change, string $path): void
    {
        $fs = $this->createMock(FsInterface::class);
        $fs->expects(static::exactly(2))
            ->method('getFileList')
            ->willReturnCallback($this->listing(...));
        $store = new FsVariantStore(
            $fs,
            onSiteDomain: false,
            listings: new VariantListings(new ArrayCache(), 'https://cdn.example.test'),
        );

        $store->has('asset/variant/uid/abc/photo.jpg');
        'write' === $change ? $store->write($path, contents: 'bytes') : $store->deleteFolder($path);
        $store->has('asset/variant/uid/abc/photo.jpg');
    }

    /**
     * @throws StorageFailedException
     */
    #[Test]
    public function listsAnAssetOnceForAllItsVariants(): void
    {
        $fs = $this->createMock(FsInterface::class);
        $fs->expects(static::once())
            ->method('getFileList')
            ->willReturnCallback($this->listing(...));
        $store = new FsVariantStore(
            $fs,
            onSiteDomain: false,
            listings: new VariantListings(new ArrayCache(), 'https://cdn.example.test'),
        );

        static::assertSame(
            [true, false],
            [$store->has('asset/variant/uid/abc/photo.jpg'), $store->has('asset/variant/uid/def/photo.jpg')],
        );
    }

    /**
     * @throws StorageFailedException
     */
    #[Test]
    public function listsOnlyTheFoldersDirectlyInsideAFolder(): void
    {
        $listing = static fn(string $type, string $basename): FsListing => new FsListing([
            'type'     => $type,
            'dirname'  => 'asset/variant',
            'basename' => $basename,
        ]);
        $fs = $this->createStub(FsInterface::class);
        $fs->method('getFileList')->willReturnCallback(static function () use ($listing): Generator {
            yield $listing(
                type: 'dir',
                basename: 'one',
            );
            yield $listing(
                type: 'file',
                basename: 'stray.txt',
            );
            yield $listing(
                type: 'dir',
                basename: 'two',
            );
        });

        static::assertSame(['one', 'two'], (new FsVariantStore($fs, onSiteDomain: true))->folders('asset/variant'));
    }

    /**
     * @throws StorageFailedException
     */
    #[Test]
    public function passesReadsAndChecksThrough(): void
    {
        $fs = $this->createStub(FsInterface::class);
        $fs->method('fileExists')->willReturn(true);
        $fs->method('read')->willReturn('bytes');
        $store = new FsVariantStore($fs, onSiteDomain: true);

        static::assertSame([true, 'bytes'], [$store->exists('a.avif'), $store->read('a.avif')]);
    }

    /**
     * @throws StorageFailedException
     */
    #[Test]
    public function reportsADeleteThatFailsAsAStorageFailure(): void
    {
        $fs = $this->createStub(FsInterface::class);
        $fs->method('deleteDirectory')->willThrowException(new FsException('Read only.'));

        $this->expectException(StorageFailedException::class);

        (new FsVariantStore($fs, onSiteDomain: true))->deleteFolder('asset/variant/abc');
    }

    /**
     * @throws StorageFailedException
     */
    #[Test]
    public function reportsAListingThatFailsAsAStorageFailure(): void
    {
        $fs = $this->createStub(FsInterface::class);
        $fs->method('getFileList')->willThrowException(new FsException('No access.'));

        $this->expectException(StorageFailedException::class);

        (new FsVariantStore($fs, onSiteDomain: true))->folders('asset/variant');
    }

    /**
     * @throws StorageFailedException
     */
    #[DataProvider('failingOperationProvider')]
    #[Test]
    public function reportsFilesystemErrorsAsStorageFailures(string $operation): void
    {
        $fs = $this->createStub(FsInterface::class);
        $fs->method($operation)->willThrowException(new FsException('Disk full.'));
        $store = new FsVariantStore($fs, onSiteDomain: true);

        $this->expectException(StorageFailedException::class);

        match ($operation) {
            'fileExists' => $store->exists('a.avif'),
            'read'       => $store->read('a.avif'),
            default      => $store->write('a.avif', contents: 'bytes'),
        };
    }

    /**
     * @throws StorageFailedException
     */
    #[Test]
    public function writesThroughToTheFilesystem(): void
    {
        $contents = 'bytes';
        $fs       = $this->createMock(FsInterface::class);
        $fs->expects(static::once())->method('write')->with('a.avif', $contents);

        (new FsVariantStore($fs, onSiteDomain: true))->write('a.avif', contents: 'bytes');
    }

    private function fs(?string $rootUrl): FsInterface
    {
        $fs = $this->createStub(FsInterface::class);
        $fs->method('getRootUrl')->willReturn($rootUrl);

        return $fs;
    }

    private function listing(): Generator
    {
        yield new FsListing(['dirname' => 'asset/variant/uid', 'basename' => 'abc', 'type' => 'dir']);
        yield new FsListing(['dirname' => 'asset/variant/uid/abc', 'basename' => 'photo.jpg', 'type' => 'file']);
    }
}
