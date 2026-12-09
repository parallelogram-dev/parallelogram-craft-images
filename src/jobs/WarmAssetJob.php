<?php

declare(strict_types=1);

namespace parallelogram\images\jobs;

use Craft;
use craft\elements\Asset;
use craft\queue\BaseJob;
use Override;
use parallelogram\images\craft\Warming;
use parallelogram\images\Plugin;

/**
 * Makes the variants of an image that was just uploaded or whose file was
 * replaced, in the size sets assigned to its volume.
 *
 * Variants that already exist are left alone, so running this twice is
 * harmless.
 *
 * @api
 */
final class WarmAssetJob extends BaseJob
{
    public int $assetId = 0;

    #[Override]
    public function execute($queue): void
    {
        $this->warm(Plugin::getInstance()?->warming(), Asset::find()->id($this->assetId)->status(null)->one());
    }

    #[Override]
    protected function defaultDescription(): ?string
    {
        return Craft::t('p-images', message: 'Making image variants');
    }

    private function warm(?Warming $warming, mixed $asset): void
    {
        if (null !== $warming && $asset instanceof Asset) {
            $warming->warmAssigned($asset);
        }
    }
}
