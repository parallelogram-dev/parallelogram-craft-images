<?php

declare(strict_types=1);

namespace parallelogram\images\picture;

use Override;
use parallelogram\images\delivery\StorageFailedException;
use parallelogram\images\delivery\VariantStoreInterface;
use parallelogram\images\variants\VariantFile;

use function rtrim;

/**
 * Links to variants kept on the variant filesystem. When its files are served
 * from the site's own domain, pages link to them there, and a missing one
 * falls through to the variant route. On a bucket or CDN, pages link straight
 * to a variant that is already stored there, and otherwise to the route on the
 * site, which makes it and redirects.
 *
 * @api
 */
final readonly class StoredVariantLinks implements VariantLinksInterface
{
    public function __construct(
        private VariantStoreInterface $store,
        private string $siteUrl,
        private ?MadeVariantsInterface $made = null,
    ) {}

    #[Override]
    public function urlFor(VariantFile $file): string
    {
        $url = $this->store->isOnSiteDomain() || $this->isMade($file->path) ? $this->store->urlFor($file->path) : null;

        return $url ?? rtrim($this->siteUrl, characters: '/') . '/' . $file->path;
    }

    private function isMade(string $path): bool
    {
        try {
            return $this->made?->has($path) ?? false;
        } catch (StorageFailedException) {
            return false;
        }
    }
}
