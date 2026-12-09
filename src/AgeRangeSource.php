<?php

declare(strict_types=1);

namespace Pam\AgeRange;

/**
 * How the age range was set, as reported by the store. Cases are only ever
 * appended: keep a default branch when you match on it.
 */
enum AgeRangeSource: int
{
    /** The person declared their own age (Play `TIER_A`, Apple `selfDeclared`). */
    case SelfDeclared = 1;

    /** A parent or guardian manages or declared the age (Play `TIER_B`, Apple `guardianDeclared`). */
    case Guardian = 2;

    /**
     * The store checked the age with an age assurance method such as an ID,
     * a payment card or a selfie (Play `TIER_C` and `TIER_D`, Apple `confirmed`).
     */
    case Verified = 3;
}
