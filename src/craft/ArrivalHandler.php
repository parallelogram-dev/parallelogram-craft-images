<?php

declare(strict_types=1);

namespace parallelogram\images\craft;

use Closure;
use craft\elements\Asset;
use craft\events\ModelEvent;
use craft\queue\JobInterface;
use parallelogram\images\jobs\RemoveStaleVariantsJob;
use parallelogram\images\jobs\WarmAssetJob;
use parallelogram\images\models\Settings;

/**
 * Decides which jobs a saved asset needs, and hands them to a queue.
 *
 * A replaced resizable file loses its outdated variants; when variants are
 * made on upload, a new or replaced one then has its variants made. The
 * removal is pushed first so the queue runs the jobs in that order.
 *
 * @internal
 */
final readonly class ArrivalHandler
{
    /**
     * @param Closure(JobInterface): mixed $push
     */
    public function __construct(
        private Closure $push,
        private bool $warmOnUpload,
    ) {}

    /**
     * Variants are made on upload only when that is turned on and somewhere
     * to store them has been chosen.
     *
     * @param Closure(JobInterface): mixed $push
     */
    public static function forSettings(Settings $settings, Closure $push): self
    {
        return new self($push, $settings->warmOnUpload && $settings->isConfigured());
    }

    public function handle(Asset $asset, ModelEvent $event): void
    {
        if (null === $asset->id || ! NewFile::arrived($asset, $event) || null === AssetSource::from($asset)) {
            return;
        }

        if (! $event->isNew) {
            ($this->push)(new RemoveStaleVariantsJob(['assetId' => $asset->id]));
        }

        if ($this->warmOnUpload) {
            ($this->push)(new WarmAssetJob(['assetId' => $asset->id]));
        }
    }
}
