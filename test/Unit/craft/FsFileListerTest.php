<?php

declare(strict_types=1);

namespace parallelogram\images\test\Unit\craft;

use craft\base\FsInterface;
use craft\errors\FsException;
use craft\models\FsListing;
use Generator;
use parallelogram\images\craft\FsFileLister;
use parallelogram\images\delivery\StorageFailedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(FsFileLister::class)]
#[UsesClass(StorageFailedException::class)]
#[Group('unit')]
final class FsFileListerTest extends TestCase
{
    private static function listing(): Generator
    {
        yield new FsListing(['dirname' => 'asset/variant/uid', 'basename' => 'abc', 'type' => 'dir']);
        yield new FsListing(['dirname' => 'asset/variant/uid/abc', 'basename' => 'photo.jpg', 'type' => 'file']);
    }

    /**
     * @throws StorageFailedException
     */
    #[Test]
    public function listsFilesByParentFolderAndNameLeavingFoldersOut(): void
    {
        $fs = static::createStub(FsInterface::class);
        $fs->method('getFileList')->willReturnCallback(self::listing(...));

        static::assertSame(['abc/photo.jpg'], (new FsFileLister($fs))->files('asset/variant/uid'));
    }

    /**
     * @throws StorageFailedException
     */
    #[Test]
    public function reportsAListingThatFails(): void
    {
        $fs = static::createStub(FsInterface::class);
        $fs->method('getFileList')->willThrowException(new FsException('down'));

        $this->expectException(StorageFailedException::class);
        $this->expectExceptionMessage("Couldn't list asset/variant/uid.");

        (new FsFileLister($fs))->files('asset/variant/uid');
    }
}
