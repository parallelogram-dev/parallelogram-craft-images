<?php

declare(strict_types=1);

namespace parallelogram\images\craft;

use craft\base\FsInterface;
use craft\elements\Asset;
use yii\base\Exception;
use yii\caching\CacheInterface;
use yii\mutex\Mutex;

/**
 * The parts of a running Craft site that variant delivery needs, so the
 * wiring can be tested without one.
 *
 * @internal
 */
interface CraftEnvironmentInterface
{
    public function cache(): ?CacheInterface;

    public function filesystem(string $handle): ?FsInterface;

    public function findAsset(string $uid): ?Asset;

    /**
     * Whether an image library can be used: `vips`, `imagick` or `gd`.
     */
    public function hasLibrary(string $name): bool;

    public function mutex(): Mutex;

    /**
     * A setting with environment variables and aliases resolved.
     */
    public function parse(string $value): string;

    /**
     * @throws Exception When there is no site to take the URL from.
     */
    public function siteUrl(): string;

    public function volumeOf(string $assetUid): ?string;
}
