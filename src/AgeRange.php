<?php

declare(strict_types=1);

namespace Pam\AgeRange;

use InvalidArgumentException;
use Pam\Native\Async\Promise;
use Pam\Native\Async\PromiseState;
use Pam\Native\Async\Thenable;
use Pam\Native\Modules\NativeModuleException;
use Pam\Native\Modules\NativeModuleResult;
use Pam\Native\Modules\NativeModules;
use Throwable;

/**
 * The person's age range from the app store: Google Play Age Signals on
 * Android, Declared Age Range on iOS 26 and later.
 *
 * The answer is never logged or sent anywhere by this plugin. Google Play
 * only allows it for age-appropriate experiences: no advertising, marketing,
 * profiling or analytics.
 */
final class AgeRange
{
    /** Native module name shared by the Android and iOS implementations. */
    public const string MODULE = 'age-range';

    /** Google Play's default bands (0-12, 13-15, 16-17, 18+) as iOS age gates. */
    public const array DEFAULT_GATES = [13, 16, 18];

    /**
     * No store age range API here: iOS before 26, an app built with an SDK
     * older than iOS 26's, or a native host built without this plugin.
     */
    public const string ERROR_UNSUPPORTED = 'unsupported';

    /** No foreground screen (Android activity, iOS view controller) to show the store's prompt on. */
    public const string ERROR_NO_SCREEN = 'noScreen';

    /** The store reported the range as shared but sent no bounds. */
    public const string ERROR_NO_RANGE = 'noRange';

    /** The native module answered outside its contract. */
    public const string ERROR_INVALID_RESPONSE = 'invalidResponse';

    /**
     * The store's API failed in a way the native module does not map (an error
     * of another type), or answered in a shape it does not know.
     */
    public const string ERROR_UNEXPECTED = 'unexpectedError';

    /** @var array<string, list<Promise<AgeRangeResult>>> requests waiting for the store, by age gates */
    private static array $waiting = [];

    private function __construct()
    {
    }

    /**
     * Asks the store for the person's age range. The store may show its own
     * prompt the first time. The returned Thenable always fulfills with an
     * AgeRangeResult: store errors become AgeRangeStatus::Unavailable, never
     * an exception. Calls made while one with the same gates is waiting share
     * its answer, so the prompt is not shown twice.
     *
     * @param list<int> $gates one to three ascending ages, at least two years
     *                         apart, that bound the ranges iOS returns. Google
     *                         Play ignores them: its bands are the defaults
     *                         above or the ones set in the Play Console.
     * @return Thenable<AgeRangeResult>
     */
    public static function request(array $gates = self::DEFAULT_GATES): Thenable
    {
        $gates = self::validGates($gates);
        $key = implode(',', $gates);
        /** @var Promise<AgeRangeResult> $promise settle() resolves it with an AgeRangeResult only */
        $promise = new Promise();
        if (isset(self::$waiting[$key])) {
            self::$waiting[$key][] = $promise;

            return $promise;
        }
        self::$waiting[$key] = [$promise];
        $payload = [];
        foreach ($gates as $index => $gate) {
            $payload['gate'.($index + 1)] = $gate;
        }
        try {
            NativeModules::call(
                self::MODULE,
                'request',
                $payload,
                static function (NativeModuleResult $result) use ($key): void {
                    self::settle($key, self::decode($result));
                },
                static function (NativeModuleException $failure) use ($key): void {
                    self::settle($key, new AgeRangeResult(AgeRangeStatus::Unavailable, error: self::ERROR_UNSUPPORTED));
                },
            );
        } catch (Throwable $error) {
            unset(self::$waiting[$key]);

            throw $error;
        }

        return $promise;
    }

    /**
     * @param array<array-key, mixed> $gates
     * @return list<int>
     */
    private static function validGates(array $gates): array
    {
        if (!array_is_list($gates) || $gates === [] || count($gates) > 3) {
            throw new InvalidArgumentException('Pass one to three age gates.');
        }
        $previous = 0;
        foreach ($gates as $gate) {
            if (!is_int($gate) || $gate - $previous < 2) {
                throw new InvalidArgumentException(
                    'Age gates are ascending integers, the first at least 2 and each at least 2 above the previous.',
                );
            }
            $previous = $gate;
        }

        /** @var list<int> $gates */
        return $gates;
    }

    private static function settle(string $key, AgeRangeResult $result): void
    {
        $promises = self::$waiting[$key] ?? [];
        unset(self::$waiting[$key]);
        foreach ($promises as $promise) {
            if ($promise->state() === PromiseState::Pending) {
                $promise->resolve($result);
            }
        }
    }

    private static function decode(NativeModuleResult $result): AgeRangeResult
    {
        try {
            $values = $result->values();
            $status = AgeRangeStatus::tryFrom(self::integer($values, 'status') ?? 0)
                ?? throw new InvalidArgumentException('Unknown age range status.');
            $source = self::integer($values, 'source');
            $mandatory = $values['mandatory'] ?? false;
            if (!is_bool($mandatory)) {
                throw new InvalidArgumentException('mandatory must be a boolean.');
            }

            return new AgeRangeResult(
                $status,
                self::integer($values, 'lower'),
                self::integer($values, 'upper'),
                $source === null ? null : (AgeRangeSource::tryFrom($source) ?? throw new InvalidArgumentException('Unknown age range source.')),
                $mandatory,
                self::text($values, 'error'),
            );
        } catch (InvalidArgumentException) {
            return new AgeRangeResult(AgeRangeStatus::Unavailable, error: self::ERROR_INVALID_RESPONSE);
        }
    }

    /** @param array<string, string|int|float|bool> $values */
    private static function integer(array $values, string $key): ?int
    {
        $value = $values[$key] ?? null;

        return $value === null || is_int($value) ? $value : throw new InvalidArgumentException("{$key} must be an integer.");
    }

    /** @param array<string, string|int|float|bool> $values */
    private static function text(array $values, string $key): ?string
    {
        $value = $values[$key] ?? null;

        return $value === null || is_string($value) ? $value : throw new InvalidArgumentException("{$key} must be text.");
    }
}
