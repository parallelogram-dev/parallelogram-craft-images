<?php

declare(strict_types=1);

namespace parallelogram\images\craft;

use craft\base\Element;
use craft\elements\Asset;
use craft\events\ModelEvent;
use craft\helpers\Queue;
use parallelogram\images\jobs\DeleteVariantsJob;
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
    public static function queueForArrival(ModelEvent $event): void
    {
        $asset = $event->sender;

        $settings = Plugin::getInstance()?->getSettings();

        if ($asset instanceof Asset && null !== $settings) {
            ArrivalHandler::forSettings($settings, Queue::push(...))->handle($asset, $event);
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
}
