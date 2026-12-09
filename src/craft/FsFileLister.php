<?php

declare(strict_types=1);

namespace parallelogram\images\craft;

use craft\base\FsInterface;
use craft\errors\FsException;
use craft\models\FsListing;
use parallelogram\images\delivery\StorageFailedException;

use function basename;

/**
 * Lists the files below a folder of a Craft filesystem.
 *
 * @internal
 */
final readonly class FsFileLister
{
    public function __construct(
        private FsInterface $fs,
    ) {}

    /**
     * @return list<string> Each file, as `{parent folder}/{name}`.
     * @throws StorageFailedException
     */
    public function files(string $path): array
    {
        $files = [];

        try {
            /** @var iterable<FsListing> $listings */
            $listings = $this->fs->getFileList($path);

            foreach ($listings as $listing) {
                if ($listing->getIsDir()) {
                    continue;
                }

                $files[] = basename($listing->getDirname()) . '/' . $listing->getBasename();
            }
        } catch (FsException $exception) {
            throw new StorageFailedException("Couldn't list {$path}.", previous: $exception);
        }

        return $files;
    }
}
