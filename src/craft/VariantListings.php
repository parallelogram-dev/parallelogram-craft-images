<?php

declare(strict_types=1);

namespace parallelogram\images\craft;

use Closure;
use parallelogram\images\delivery\StorageFailedException;
use yii\caching\CacheInterface;

use function array_filter;
use function array_values;
use function is_array;
use function is_string;

/**
 * Remembers the variant files listed for each asset, for up to a day.
 *
 * @internal
 */
final readonly class VariantListings
{
    private const int FAILURE_SECONDS = 60;

    private const int SECONDS = 86_400;

    public function __construct(
        private CacheInterface $cache,
        private string $rootUrl,
    ) {}

    public function forget(string $folder): void
    {
        $this->cache->delete($this->key($folder));
    }

    /**
     * The remembered names for a folder, listing it when there are none. A
     * listing that fails counts as empty for a minute, so an unreachable
     * filesystem isn't asked again for every variant on a page.
     *
     * @param Closure(string): list<string> $list
     * @return list<string>
     * @throws StorageFailedException
     */
    public function remembering(string $folder, Closure $list): array
    {
        /** @var mixed $names */
        $names = $this->cache->get($this->key($folder));

        if (is_array($names)) {
            return array_values(array_filter($names, is_string(...)));
        }

        try {
            $names = $list($folder);
        } catch (StorageFailedException $exception) {
            $this->cache->set($this->key($folder), [], self::FAILURE_SECONDS);

            throw $exception;
        }

        $this->cache->set($this->key($folder), $names, self::SECONDS);

        return $names;
    }

    /**
     * @return array{string, string, string}
     */
    private function key(string $folder): array
    {
        return [self::class, $this->rootUrl, $folder];
    }
}
