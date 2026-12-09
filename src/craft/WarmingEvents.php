<?php

declare(strict_types=1);

namespace parallelogram\images\craft;

use craft\base\Element;
use craft\elements\Asset;
use craft\events\ModelEvent;
use craft\helpers\Queue;
use parallelogram\images\jobs\DeleteVariantsJob;
use parallelogram\images\jobs\RemoveStaleVariantsJob;
use parallelogram\images\jobs\WarmAssetJob;
use parallelogram\images\Plugin;
use yii\base\Event;

/**
 * Queues removing an image's variants when the asset is deleted, and its
 * outdated ones when its file is replaced. When `warmOnUpload` is on, also
 * queues making the variants of a new or replaced file; otherwise nothing is
 * made ahead of time from here.
 *
 * @internal
 */
final class WarmingEvents
{
    /**
     * A replaced file loses its outdated variants; with `warmOnUpload` on,
     * a new or replaced file then gets its variants made. The warm job is
     * pushed after the removal so the queue runs them in that order.
     */
    public static function queueForArrival(ModelEvent $event): void
    {
        $asset = $event->sender;

        if (! $asset instanceof Asset || null === $asset->id || ! self::isResizableArrival($asset, $event)) {
            return;
        }

        if (! $event->isNew) {
            Queue::push(new RemoveStaleVariantsJob(['assetId' => $asset->id]));
        }

        if (self::warmsOnUpload()) {
            Queue::push(new WarmAssetJob(['assetId' => $asset->id]));
        }
    }

    public static function queueForDeletion(Event $event): void
    {
        $asset = $event->sender;

        if ($asset instanceof Asset && null !== $asset->uid) {
            Queue::push(new DeleteVariantsJob(['assetUid' => $asset->uid]));
        }
    }

    /**
     * Safe to call more than once: each handler is only ever attached once.
     */
    public static function register(): void
    {
        $handlers = [
            [Asset::class, Element::EVENT_AFTER_SAVE, [self::class, 'queueForArrival']],
            [Asset::class, Element::EVENT_AFTER_DELETE, [self::class, 'queueForDeletion']],
        ];

        foreach ($handlers as [$class, $name, $handler]) {
            Event::off($class, $name, $handler);
            Event::on($class, $name, $handler);
        }
    }

    private static function isResizableArrival(Asset $asset, ModelEvent $event): bool
    {
        return (
            NewFile::arrived($asset, $event)
                && null !== AssetSource::from($asset)
                && (! $event->isNew || self::warmsOnUpload())
        );
    }

    private static function warmsOnUpload(): bool
    {
        $settings = Plugin::getInstance()?->getSettings();

        return null !== $settings && $settings->warmOnUpload && $settings->isConfigured();
    }
}
