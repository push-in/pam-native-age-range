<?php

declare(strict_types=1);

namespace Pam\AgeRange;

/**
 * What the app store answered. Cases are only ever appended: keep a default
 * branch when you match on it.
 */
enum AgeRangeStatus: int
{
    /** The store shared the person's age range; `lower` is always set. */
    case Shared = 1;

    /** The person, or their parent or guardian, chose not to share it. */
    case Declined = 2;

    /**
     * Android only: Google Play requires the person to verify their age, or a
     * parent to set up supervision, in the Play Store app first.
     */
    case VerificationRequired = 3;

    /** The store gave no answer; `AgeRangeResult::$error` says why. */
    case Unavailable = 4;
}
