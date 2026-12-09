<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Pam\AgeRange\AgeRange;
use Pam\AgeRange\AgeRangePluginProvider;
use Pam\AgeRange\AgeRangeResult;
use Pam\AgeRange\AgeRangeSource;
use Pam\AgeRange\AgeRangeStatus;
use Pam\Native\Async\PromiseState;
use Pam\Native\Async\Thenable;
use Pam\Native\ModuleResultStatus;
use Pam\Native\Modules\NativeModuleResult;
use Pam\Native\Modules\NativeModules;
use Pam\Native\Plugin\PluginProvider;
use Pam\Native\PluginKit\ManifestValidator;
use Pam\Native\Testing\DispatchMode;
use Pam\Native\Testing\FakeNativeModuleTransport;
use Pam\Native\Tooling\MobileRuntimeAudit;

final class Tally
{
    public static int $passed = 0;
    public static int $failed = 0;
}

function check(string $name, Closure $test): void
{
    try {
        $test();
        ++Tally::$passed;
    } catch (Throwable $error) {
        ++Tally::$failed;
        fwrite(STDERR, "FAIL {$name}: ".$error::class.': '.$error->getMessage()."\n");
    }
}

function same(mixed $expected, mixed $actual, string $what = 'value'): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($what.': expected '.var_export($expected, true).', got '.var_export($actual, true));
    }
}

function throws(string $class, Closure $test): void
{
    try {
        $test();
    } catch (Throwable $error) {
        if ($error instanceof $class) {
            return;
        }
        throw new RuntimeException("expected {$class}, got ".$error::class.': '.$error->getMessage(), 0, $error);
    }
    throw new RuntimeException("expected {$class}, nothing was thrown");
}

/** The fulfilled value of a settled Thenable; fails on a rejection or a pending promise. */
function answer(Thenable $promise): AgeRangeResult
{
    $value = null;
    $promise->then(
        static function (mixed $result) use (&$value): void {
            $value = $result;
        },
        static function (Throwable $error): never {
            throw new RuntimeException('the request rejected: '.$error->getMessage(), 0, $error);
        },
    );
    if (!$value instanceof AgeRangeResult) {
        throw new RuntimeException('the request did not fulfill with an AgeRangeResult (state '.$promise->state()->name.')');
    }

    return $value;
}

function fake(): FakeNativeModuleTransport
{
    $transport = new FakeNativeModuleTransport();
    NativeModules::useTransport($transport);

    return $transport;
}

/** @param array<string, string|int|float|bool> $values */
function store(array $values): AgeRangeResult
{
    $transport = fake();
    $transport->succeed(AgeRange::MODULE, 'request', $values);
    $result = answer(AgeRange::request());
    $transport->assertSatisfied();

    return $result;
}

/** @return array<string, string|int|float|bool> */
function sentPayload(FakeNativeModuleTransport $transport): array
{
    $call = $transport->lastCall() ?? throw new RuntimeException('no native call was made');

    return (new NativeModuleResult(ModuleResultStatus::Success, $call->payload))->values();
}

check('a supervised teen in a region where sharing is mandatory', static function (): void {
    $result = store(['status' => 1, 'lower' => 13, 'upper' => 15, 'source' => 2, 'mandatory' => true]);
    same(AgeRangeStatus::Shared, $result->status, 'status');
    same(13, $result->lower, 'lower');
    same(15, $result->upper, 'upper');
    same(AgeRangeSource::Guardian, $result->source, 'source');
    same(true, $result->mandatory, 'mandatory');
    same(null, $result->error, 'error');
});

check('an open range: 18+ has no upper bound', static function (): void {
    $result = store(['status' => 1, 'lower' => 18, 'source' => 3, 'mandatory' => false]);
    same(18, $result->lower, 'lower');
    same(null, $result->upper, 'upper');
    same(AgeRangeSource::Verified, $result->source, 'source');
    same(false, $result->mandatory, 'mandatory');
});

check('the youngest band starts at zero and a self-declared source', static function (): void {
    $result = store(['status' => 1, 'lower' => 0, 'upper' => 12, 'source' => 1, 'mandatory' => false]);
    same([0, 12, AgeRangeSource::SelfDeclared], [$result->lower, $result->upper, $result->source]);
});

check('a source the store did not give stays null', static function (): void {
    $result = store(['status' => 1, 'lower' => 16, 'upper' => 17, 'mandatory' => false]);
    same(AgeRangeStatus::Shared, $result->status, 'status');
    same(null, $result->source, 'source');
});

check('declined carries no range', static function (): void {
    $result = store(['status' => 2, 'mandatory' => false]);
    same(AgeRangeStatus::Declined, $result->status, 'status');
    same([null, null, null, null], [$result->lower, $result->upper, $result->source, $result->error]);
});

check('verification required keeps the mandatory flag', static function (): void {
    $result = store(['status' => 3, 'mandatory' => true]);
    same(AgeRangeStatus::VerificationRequired, $result->status, 'status');
    same(true, $result->mandatory, 'mandatory');
});

check('a store error is an Unavailable answer with its code, not an exception', static function (): void {
    $result = store(['status' => 4, 'error' => 'NETWORK_ERROR', 'mandatory' => true]);
    same(AgeRangeStatus::Unavailable, $result->status, 'status');
    same('NETWORK_ERROR', $result->error, 'error');
    same(true, $result->mandatory, 'mandatory');
});

check('mandatory defaults to false when the module leaves it out', static function (): void {
    same(false, store(['status' => 2])->mandatory);
});

check('a host without the native module answers unsupported', static function (): void {
    $transport = fake();
    $transport->fail(AgeRange::MODULE, 'request', 'Unknown native module age-range');
    $result = answer(AgeRange::request());
    same(AgeRangeStatus::Unavailable, $result->status, 'status');
    same(AgeRange::ERROR_UNSUPPORTED, $result->error, 'error');
});

check('an answer outside the contract is invalidResponse', static function (): void {
    $broken = [
        'unknown status' => ['status' => 9],
        'missing status' => ['mandatory' => true],
        'shared without lower' => ['status' => 1, 'upper' => 12],
        'inverted bounds' => ['status' => 1, 'lower' => 16, 'upper' => 13],
        'negative lower' => ['status' => 1, 'lower' => -1],
        'unknown source' => ['status' => 1, 'lower' => 18, 'source' => 7],
        'text bound' => ['status' => 1, 'lower' => '18'],
        'integer flag' => ['status' => 2, 'mandatory' => 1],
        'declined with a range' => ['status' => 2, 'lower' => 18],
        'unavailable without error' => ['status' => 4],
        'error on a shared answer' => ['status' => 1, 'lower' => 18, 'error' => 'NETWORK_ERROR'],
        'error with spaces' => ['status' => 4, 'error' => 'not an identifier'],
    ];
    foreach ($broken as $case => $values) {
        $result = store($values);
        same(AgeRangeStatus::Unavailable, $result->status, $case);
        same(AgeRange::ERROR_INVALID_RESPONSE, $result->error, $case);
    }
});

check('the iOS age gates go to the module as gate1..gate3', static function (): void {
    $transport = fake();
    $transport->succeed(AgeRange::MODULE, 'request', ['status' => 2]);
    answer(AgeRange::request());
    same(['gate1' => 13, 'gate2' => 16, 'gate3' => 18], sentPayload($transport), 'default gates');

    $transport->succeed(AgeRange::MODULE, 'request', ['status' => 2]);
    answer(AgeRange::request(gates: [18]));
    same(['gate1' => 18], sentPayload($transport), 'one gate');

    $transport->succeed(AgeRange::MODULE, 'request', ['status' => 2]);
    answer(AgeRange::request(gates: [2, 4]));
    same(['gate1' => 2, 'gate2' => 4], sentPayload($transport), 'two gates');
    $transport->assertSatisfied();
});

check('invalid age gates are rejected before any native call', static function (): void {
    $transport = fake();
    $invalid = [[], [13, 16, 18, 21], [16, 13], [13, 14], [1], [0, 13], [-2], [13, 13], ['13'], [13.0], ['a' => 13], [1 => 13]];
    foreach ($invalid as $gates) {
        throws(InvalidArgumentException::class, static fn (): Thenable => AgeRange::request($gates)); // @phpstan-ignore argument.type
    }
    same([], $transport->calls(), 'native calls');
});

check('requests made while the store answers share one native call', static function (): void {
    $transport = fake();
    $transport->succeed(AgeRange::MODULE, 'request', ['status' => 1, 'lower' => 18, 'mandatory' => false], DispatchMode::Deferred);
    $first = AgeRange::request();
    $second = AgeRange::request([13, 16, 18]);
    same(PromiseState::Pending, $first->state(), 'first before the answer');
    $transport->assertCalled(AgeRange::MODULE, 'request', 1);

    $transport->flush();
    same(answer($first), answer($second), 'shared answer');
    same(18, answer($second)->lower, 'lower');

    $transport->succeed(AgeRange::MODULE, 'request', ['status' => 2]);
    same(AgeRangeStatus::Declined, answer(AgeRange::request())->status, 'a later request asks again');
    $transport->assertCalled(AgeRange::MODULE, 'request', 2);
});

check('different age gates are separate requests', static function (): void {
    $transport = fake();
    $transport->succeed(AgeRange::MODULE, 'request', ['status' => 2], DispatchMode::Deferred);
    $transport->succeed(AgeRange::MODULE, 'request', ['status' => 1, 'lower' => 18, 'mandatory' => false], DispatchMode::Deferred);
    $teen = AgeRange::request([13, 16, 18]);
    $adult = AgeRange::request([18]);
    $transport->assertCalled(AgeRange::MODULE, 'request', 2);
    $transport->flush();
    same(AgeRangeStatus::Declined, answer($teen)->status, 'teen gates');
    same(AgeRangeStatus::Shared, answer($adult)->status, 'adult gate');
});

check('a cancelled request does not affect the one sharing its call', static function (): void {
    $transport = fake();
    $transport->succeed(AgeRange::MODULE, 'request', ['status' => 1, 'lower' => 13, 'upper' => 15, 'mandatory' => false], DispatchMode::Deferred);
    $left = AgeRange::request();
    $kept = AgeRange::request();
    $left->cancel();
    $transport->flush();
    same(PromiseState::Cancelled, $left->state(), 'cancelled');
    same(15, answer($kept)->upper, 'kept');
});

check('a bridge that throws does not leave a request waiting forever', static function (): void {
    $transport = fake();
    throws(LogicException::class, static fn (): Thenable => AgeRange::request());
    $transport->succeed(AgeRange::MODULE, 'request', ['status' => 2]);
    same(AgeRangeStatus::Declined, answer(AgeRange::request())->status, 'next request');
    $transport->assertCalled(AgeRange::MODULE, 'request', 2);
});

check('a result keeps the store answer consistent', static function (): void {
    throws(InvalidArgumentException::class, static fn (): AgeRangeResult => new AgeRangeResult(AgeRangeStatus::Shared));
    throws(InvalidArgumentException::class, static fn (): AgeRangeResult => new AgeRangeResult(AgeRangeStatus::Shared, 18, 12));
    throws(InvalidArgumentException::class, static fn (): AgeRangeResult => new AgeRangeResult(AgeRangeStatus::Declined, lower: 18));
    throws(InvalidArgumentException::class, static fn (): AgeRangeResult => new AgeRangeResult(AgeRangeStatus::Declined, source: AgeRangeSource::Guardian));
    throws(InvalidArgumentException::class, static fn (): AgeRangeResult => new AgeRangeResult(AgeRangeStatus::Unavailable));
    throws(InvalidArgumentException::class, static fn (): AgeRangeResult => new AgeRangeResult(AgeRangeStatus::Declined, error: 'NETWORK_ERROR'));
    same(18, (new AgeRangeResult(AgeRangeStatus::Shared, 18))->lower, 'valid open range');
});

check('PHP enums match the wire contract in pam-native.idl.json', static function (): void {
    $idl = json_decode((string) file_get_contents(dirname(__DIR__).'/pam-native.idl.json'), true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($idl) || !is_array($idl['enums'] ?? null) || !is_array($idl['records'] ?? null)) {
        throw new RuntimeException('pam-native.idl.json has no enums or records');
    }
    $cases = static fn (array $enumCases): array => array_combine(
        array_map(static fn (UnitEnum $case): string => $case->name, $enumCases),
        array_map(static fn (BackedEnum $case): int|string => $case->value, $enumCases),
    );
    same($idl['enums']['AgeRangeStatus'] ?? null, $cases(AgeRangeStatus::cases()), 'AgeRangeStatus');
    same($idl['enums']['AgeRangeSource'] ?? null, $cases(AgeRangeSource::cases()), 'AgeRangeSource');
    $record = $idl['records']['AgeRangeResult'] ?? null;
    if (!is_array($record)) {
        throw new RuntimeException('pam-native.idl.json has no AgeRangeResult record');
    }
    same(['status', 'lower', 'upper', 'source', 'mandatory', 'error'], array_keys($record), 'AgeRangeResult fields');
    $constructor = (new ReflectionClass(AgeRangeResult::class))->getConstructor() ?? throw new RuntimeException('no constructor');
    same(array_keys($record), array_map(static fn (ReflectionParameter $parameter): string => $parameter->name, $constructor->getParameters()), 'PHP fields');
});

check('the plugin manifest is valid and names this provider', static function (): void {
    $root = dirname(__DIR__);
    $result = (new ManifestValidator())->validateFile($root.'/pam-native.plugin.json');
    if (!$result->passed()) {
        throw new RuntimeException('manifest: '.json_encode($result->diagnostics, JSON_THROW_ON_ERROR));
    }
    $manifest = json_decode((string) file_get_contents($root.'/pam-native.plugin.json'), true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($manifest) || !is_array($manifest['php'] ?? null) || !is_array($manifest['modules'] ?? null)) {
        throw new RuntimeException('manifest has no php provider or modules');
    }
    $provider = $manifest['php']['provider'] ?? null;
    same(AgeRangePluginProvider::class, $provider, 'provider');
    same(true, is_string($provider) && is_a($provider, PluginProvider::class, true), 'the provider class loads and is a PluginProvider');
    $module = $manifest['modules'][0] ?? null;
    same(AgeRange::MODULE, is_array($module) ? ($module['name'] ?? null) : null, 'module name');
});

check('the plugin reasons are the strings the native modules send', static function (): void {
    $root = dirname(__DIR__);
    $kotlin = (string) file_get_contents($root.'/android/src/main/kotlin/dev/pam/agerange/AgeRangeAnswer.kt');
    $swift = (string) file_get_contents($root.'/ios/Sources/AgeRangeAnswer.swift');
    same(true, str_contains($kotlin, '"'.AgeRange::ERROR_UNEXPECTED.'"'), 'Kotlin AgeRangeAnswer.UNEXPECTED');
    same(true, str_contains($swift, '"'.AgeRange::ERROR_UNEXPECTED.'"'), 'Swift AgeRangeAnswer.unexpected');
});

check('src runs on the PAM mobile PHP runtime (MobileRuntimeAudit)', static function (): void {
    same([], (new MobileRuntimeAudit())->auditDirectory(dirname(__DIR__).'/src'), 'findings');
});

NativeModules::useTransport(null);
fwrite(STDOUT, Tally::$passed.' passed, '.Tally::$failed." failed\n");
exit(Tally::$failed === 0 ? 0 : 1);
