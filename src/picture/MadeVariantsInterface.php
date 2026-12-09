<?php

declare(strict_types=1);

namespace parallelogram\images\picture;

use parallelogram\images\delivery\StorageFailedException;

/**
 * Says which variants are already stored, cheaply enough to ask while a page
 * renders. The answer may be remembered, so it only decides where a link
 * points, never whether a variant needs making.
 *
 * @api
 */
interface MadeVariantsInterface
{
    /**
     * @throws StorageFailedException
     */
    public function has(string $path): bool;
}
