<?php

declare(strict_types=1);

namespace Pam\AgeRange;

use InvalidArgumentException;

/**
 * The store's answer to one age range request. Fields the store did not give
 * are null; nothing is inferred.
 */
final readonly class AgeRangeResult
{
    /**
     * @param int|null $lower inclusive lower bound; always set when the status is Shared
     *                        (0 for the youngest band)
     * @param int|null $upper inclusive upper bound; null for the highest band (for example 18+)
     * @param AgeRangeSource|null $source null when the store does not say how the range was set
     * @param bool $mandatory the store says this person must share their age range with apps
     *                        (a region whose law requires it, such as Brazil's Digital ECA)
     * @param string|null $error why the status is Unavailable: the store's own error name
     *                           (`NETWORK_ERROR`, `notAvailable`...) or one of the plugin's
     *                           `AgeRange::ERROR_*` reasons
     */
    public function __construct(
        public AgeRangeStatus $status,
        public ?int $lower = null,
        public ?int $upper = null,
        public ?AgeRangeSource $source = null,
        public bool $mandatory = false,
        public ?string $error = null,
    ) {
        if ($status === AgeRangeStatus::Shared) {
            if ($lower === null || $lower < 0 || ($upper !== null && $upper < $lower)) {
                throw new InvalidArgumentException('A shared age range needs 0 <= lower <= upper.');
            }
        } elseif ($lower !== null || $upper !== null || $source !== null) {
            throw new InvalidArgumentException('Only a shared answer carries an age range.');
        }
        if (($error !== null) !== ($status === AgeRangeStatus::Unavailable)) {
            throw new InvalidArgumentException('An error is set exactly when the store gave no answer.');
        }
        if ($error !== null && preg_match('/^[A-Za-z][A-Za-z0-9_.-]{0,63}$/D', $error) !== 1) {
            throw new InvalidArgumentException('An age range error is a short identifier.');
        }
    }
}
