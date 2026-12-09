<?php

declare(strict_types=1);

namespace parallelogram\images\craft;

use craft\base\FsInterface;
use craft\errors\FsException;
use craft\models\FsListing;
use Override;
use parallelogram\images\delivery\StorageFailedException;
use parallelogram\images\delivery\VariantFoldersInterface;
use parallelogram\images\delivery\VariantStoreInterface;
use parallelogram\images\picture\MadeVariantsInterface;
use yii\caching\CacheInterface;

use function array_map;
use function basename;
use function dirname;
use function explode;
use function implode;
use function in_array;
use function is_string;
use function parse_url;
use function rawurlencode;
use function rtrim;
use function str_starts_with;

use const PHP_URL_HOST;

/**
 * Keeps variants on a Craft filesystem.
 *
 * Which of an asset's variants are stored is listed once and remembered until
 * one is written or removed here.
 *
 * @internal
 */
final readonly class FsVariantStore implements VariantStoreInterface, VariantFoldersInterface, MadeVariantsInterface
{
    public function __construct(
        private FsInterface $fs,
        private bool $onSiteDomain,
        private ?VariantListings $listings = null,
    ) {}

    /**
     * A store for a filesystem, working out whether its URLs are on the site's
     * own domain: a root-relative URL, or an absolute one on the site's host.
     */
    public static function forFilesystem(FsInterface $fs, string $siteUrl, ?CacheInterface $cache = null): self
    {
        $rootUrl  = $fs->getRootUrl() ?? '';
        $listings = null === $cache ? null : new VariantListings($cache, $rootUrl);

        if ('' === $rootUrl) {
            return new self($fs, false, $listings);
        }

        if (str_starts_with($rootUrl, '/') && ! str_starts_with($rootUrl, '//')) {
            return new self($fs, true, $listings);
        }

        $rootHost = parse_url($rootUrl, PHP_URL_HOST);
        $siteHost = parse_url($siteUrl, PHP_URL_HOST);

        return new self($fs, is_string($rootHost) && $rootHost === $siteHost, $listings);
    }

    #[Override]
    public function deleteFolder(string $path): void
    {
        try {
            $this->fs->deleteDirectory($path);
        } catch (FsException $exception) {
            throw new StorageFailedException("Couldn't delete {$path}.", previous: $exception);
        } finally {
            $this->listings?->forget($path);
            $this->listings?->forget(dirname($path));
        }
    }

    #[Override]
    public function exists(string $path): bool
    {
        try {
            return $this->fs->fileExists($path);
        } catch (FsException $exception) {
            throw new StorageFailedException("Couldn't check for {$path}.", previous: $exception);
        }
    }

    /**
     * @return list<string>
     */
    #[Override]
    public function folders(string $path): array
    {
        $names = [];

        try {
            /** @var iterable<FsListing> $listings */
            $listings = $this->fs->getFileList($path, recursive: false);

            foreach ($listings as $listing) {
                if (! $listing->getIsDir()) {
                    continue;
                }

                $names[] = $listing->getBasename();
            }
        } catch (FsException $exception) {
            throw new StorageFailedException("Couldn't list {$path}.", previous: $exception);
        }

        return $names;
    }

    #[Override]
    public function has(string $path): bool
    {
        $asset  = dirname($path, levels: 2);
        $lister = new FsFileLister($this->fs);
        $files  = $this->listings?->remembering($asset, $lister->files(...)) ?? $lister->files($asset);

        return in_array(basename(dirname($path)) . '/' . basename($path), $files, strict: true);
    }

    #[Override]
    public function isOnSiteDomain(): bool
    {
        return $this->onSiteDomain;
    }

    #[Override]
    public function read(string $path): string
    {
        try {
            return $this->fs->read($path);
        } catch (FsException $exception) {
            throw new StorageFailedException("Couldn't read {$path}.", previous: $exception);
        }
    }

    #[Override]
    public function urlFor(string $path): ?string
    {
        $rootUrl = $this->fs->getRootUrl();

        if (null === $rootUrl) {
            return null;
        }

        return rtrim($rootUrl, characters: '/') . '/' . implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }

    #[Override]
    public function write(string $path, string $contents): void
    {
        try {
            $this->fs->write($path, $contents);
        } catch (FsException $exception) {
            throw new StorageFailedException("Couldn't write {$path}.", previous: $exception);
        }

        $this->listings?->forget(dirname($path, levels: 2));
    }
}
