<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/assets/banner-dark.svg">
  <img src=".github/assets/banner-light.svg" width="880" alt="pam-native-age-range: the app store's age range in PHP for PAM Native, from Google Play Age Signals and Declared Age Range on iOS 26+.">
</picture>

**The person's age range, as the app store reports it, in your PAM Native app.**<br>
One PHP call reads Google Play Age Signals on Android and Declared Age Range on iOS 26+, with the same result type on both.

[![Packagist](https://img.shields.io/packagist/v/pushinbr/pam-native-age-range?label=packagist&color=f53003)](https://packagist.org/packages/pushinbr/pam-native-age-range)
[![Latest release](https://img.shields.io/github/v/release/push-in/pam-native-age-range?label=release&color=e3a008)](https://github.com/push-in/pam-native-age-range/releases/latest)
![PHP 8.5](https://img.shields.io/badge/php-8.5-777bb4)
[![CI](https://img.shields.io/github/actions/workflow/status/push-in/pam-native-age-range/ci.yml?branch=main&label=ci)](https://github.com/push-in/pam-native-age-range/actions/workflows/ci.yml)
[![License](https://img.shields.io/github/license/push-in/pam-native-age-range?color=1f6feb)](LICENSE)

[Install](#install) · [Quick example](#quick-example) · [Fields by platform](#fields-by-platform) · [Brazil (Digital ECA)](#brazil-digital-eca) · [Privacy](#privacy-and-store-terms) · [Testing](#testing) · [Evaluated packages](#evaluated-packages)

</div>

<a id="install"></a>
## <picture><img src=".github/assets/icons/terminal.svg" width="22" height="22" alt=""></picture> Install

Inside a PAM Native project (core 1.55 or later):

```sh
pam composer require pushinbr/pam-native-age-range
```

Rebuild the app afterwards: the plugin adds the Google Play Age Signals library to the Android build and the `com.apple.developer.declared-age-range` entitlement to the iOS app. New to PAM? `pam init my-app --template native` creates a project (see the [PAM Native overview](https://pamphp.com/native/overview/)).

On iOS the entitlement is Apple's **Declared Age Range** capability, so the App ID you sign with must have it, as with any capability.

<a id="quick-example"></a>
## <picture><img src=".github/assets/icons/code.svg" width="22" height="22" alt=""></picture> Quick example

```php
use Pam\AgeRange\AgeRange;
use Pam\AgeRange\AgeRangeResult;
use Pam\AgeRange\AgeRangeStatus;

AgeRange::request(gates: [13, 16, 18])->then(function (AgeRangeResult $range): void {
    // Only a shared range proves an age: Declined, VerificationRequired and
    // Unavailable get the experience of the youngest audience.
    $audience = match (true) {
        $range->status !== AgeRangeStatus::Shared => 'child',
        $range->lower >= 18 => 'adult',
        $range->lower >= 13 => 'teen',
        default => 'child',
    };
    // Show the screens for $audience.
});
```

`AgeRange::request()` returns a `Thenable` that always fulfills with an `AgeRangeResult`: store errors become `AgeRangeStatus::Unavailable` with the store's error name, never an exception. It also works as a `useResource()` loader. Calls made while one with the same gates is waiting share its answer, so the store's prompt is not shown twice.

| Field | Type | Meaning |
| --- | --- | --- |
| `status` | `AgeRangeStatus` | `Shared`, `Declined`, `VerificationRequired` or `Unavailable` |
| `lower` | `?int` | Inclusive lower bound, always set when `Shared` (0 for the youngest band) |
| `upper` | `?int` | Inclusive upper bound; `null` for the highest band, such as 18+ |
| `source` | `?AgeRangeSource` | `SelfDeclared`, `Guardian` or `Verified`; `null` when the store does not say |
| `mandatory` | `bool` | The store says this person must share their age range with apps, because a law requires it in their region |
| `error` | `?string` | Set only when `Unavailable`: the store's error name or one of the plugin reasons below |

The enums are append-only: new cases may come in a minor release, so keep a default branch when you `match` on them.

**Age gates.** iOS asks with one to three gates (ascending, the first at least 2, each at least 2 above the previous) and returns the band the person is in. The default, `[13, 16, 18]`, gives the same bands as Google Play's defaults. Google Play ignores the gates: its bands are 0-12, 13-15, 16-17 and 18+, or the [custom ranges](https://developer.android.com/google/play/age-signals/understand-age-signals-responses#custom-age-ranges) set on the Age signals page of the Play Console. Read `lower` and `upper` instead of assuming a band.

<a id="fields-by-platform"></a>
## <picture><img src=".github/assets/icons/grid.svg" width="22" height="22" alt=""></picture> Fields by platform

| Field | Android: Google Play Age Signals 0.0.6 | iOS 26+: Declared Age Range |
| --- | --- | --- |
| `status` | `requestAgeSignalsAccess()`: `SHARED` → `Shared`, `NOT_SHARED` → `Declined`, `VERIFICATION_REQUIRED` → `VerificationRequired`, anything else → `Unavailable` (`UNSPECIFIED`) | `requestAgeRange()`: `.sharing` → `Shared`, `.declinedSharing` → `Declined`. Never `VerificationRequired` |
| `lower` | `checkAgeSignals().ageLower()` | `lowerBound`; `nil` means below the lowest gate, reported as 0 |
| `upper` | `checkAgeSignals().ageUpper()` | `upperBound` |
| `source` | `ageRangeSource()`: `TIER_A` → `SelfDeclared`, `TIER_B` → `Guardian`, `TIER_C` and `TIER_D` → `Verified` | `ageRangeDeclaration`: `selfDeclared` → `SelfDeclared`, `guardianDeclared` → `Guardian`, `confirmed` (26.5) and the six `…Checked` values (26.2 to 26.4) → `Verified` |
| `mandatory` | `getApplicableAgeFeatures()` contains `MANDATORY_SHARING` | 26.4+: `requiredRegulatoryFeatures` contains `declaredAgeRangeRequired`; 26.2 and 26.3: `isEligibleForAgeFeatures`; earlier: `false` |
| `error` | The `AgeSignalsErrorCode` name, for example `NETWORK_ERROR` or `APP_NOT_OWNED` | The `AgeRangeService.Error` case, for example `notAvailable` or `invalidRequest` |

Android follows Google's order: the applicable features, then access (Google Play may show its own prompt), then the signals once access is `SHARED`. If the features call fails, the answer is `Unavailable` and no prompt is shown. On iOS, a failed `requiredRegulatoryFeatures` or `isEligibleForAgeFeatures` call also ends the request as `Unavailable`.

A store that reports `Shared` without a lower bound, or with bounds that cannot form a range, gives `Unavailable` with `noRange`: an app never has to handle a `Shared` answer without `lower`.

**Plugin reasons** in `error`, also the `AgeRange::ERROR_*` constants:

| `error` | When |
| --- | --- |
| `unsupported` | No store age range API: iOS before 26, an iOS app built with an SDK older than iOS 26's, or a native build without this plugin (rebuild after installing it). Any failure of the native bridge itself, such as an exception thrown by the native module, is also reported this way |
| `noScreen` | No foreground Android activity or iOS view controller to show the store's prompt on |
| `noRange` | The store said the range is shared but sent no usable bounds |
| `invalidResponse` | The native module answered outside its contract (PHP and native code from different versions) |
| `unexpectedError` | The store's API failed with an error the native module does not map, or answered in a shape it does not know |

Values Apple or Google add after the SDK the app was built with are never guessed: an unknown `ageRangeDeclaration` or tier gives `source: null`, and an unknown iOS error keeps its code (`AgeRangeService.Error.<code>`). Build iOS apps with Xcode 26.5 or later to get `confirmed` and the iOS 26.4 regulatory features; iOS 27's new errors (`network`, `declinedOnboarding`, `invalidAccount`) arrive by code until the plugin is built with that SDK.

<a id="brazil-digital-eca"></a>
## <picture><img src=".github/assets/icons/shield.svg" width="22" height="22" alt=""></picture> Brazil (Digital ECA)

Brazil's Digital ECA asks apps aimed at, or likely to be used by, children and teenagers to use the age range data the app stores provide. What each store does:

- **Google Play:** starting January 2027, the Play Age Signals API returns age information for users in Brazil on a mandatory basis ([regional protections](https://developer.android.com/distribute/age-appropriate-experiences/regional-protections), [Distributing your app in Brazil](https://support.google.com/googleplay/android-developer/answer/6223646#digital_eca_requirements)).
- **App Store:** developers who distribute in Brazil use the Declared Age Range API to get the age category, and since February 24, 2026 the App Store blocks 18+ apps in Brazil for people not confirmed as adults ([Apple Developer news](https://developer.apple.com/news/?id=f5zj08ey), [age assurance Q&A](https://developer.apple.com/support/age-assurance/)).
  Apple shares the age category in Brazil only on iOS and iPadOS 27.1 or later (California needs 27.3 or later, Texas 27.4 or later; [Age assurance frameworks and updates](https://developer.apple.com/support/age-assurance/)). This plugin answers from iOS 26, but Apple does not say what the API returns in those regions on older releases, so do not build a regional age check on them.

This README is not legal advice. Whether and how the law applies to your app is for you and your counsel to decide; the links above are the stores' own pages.

<a id="privacy-and-store-terms"></a>
## <picture><img src=".github/assets/icons/shield.svg" width="22" height="22" alt=""></picture> Privacy and store terms

- The plugin does not log, store or send the answer anywhere. It goes only to the PHP code that asked.
- [Google Play's terms](https://developer.android.com/google/play/age-signals/overview#terms-service) allow the Age Signals answer only for age-appropriate content and experiences: **no advertising, marketing, user profiling or analytics**. Misuse can end your API access and get your apps removed from Google Play.
- The answer is what the device reports. If your backend unlocks content based on a range the app sends, treat it as client input: a rooted or jailbroken device, or a hooked app, can change it.
- Nothing runs in the background: the native module does no work until `AgeRange::request()` is called.
- No Android permission is added. The Play library adds two transparent, non-exported activities that show its prompt. On iOS the only addition is the entitlement.

<a id="testing"></a>
## <picture><img src=".github/assets/icons/code.svg" width="22" height="22" alt=""></picture> Testing

**In your app's PHP tests**, fake the bridge with [`pushinbr/pam-native-testing`](https://github.com/push-in/pam-native-testing):

```php
use Pam\AgeRange\AgeRange;
use Pam\Native\Modules\NativeModules;
use Pam\Native\Testing\FakeNativeModuleTransport;

$bridge = new FakeNativeModuleTransport();
$bridge->succeed(AgeRange::MODULE, 'request', ['status' => 1, 'lower' => 13, 'upper' => 15, 'source' => 2, 'mandatory' => true]);
NativeModules::useTransport($bridge);
// AgeRange::request() now fulfills with a shared 13-15 range set by a guardian.
```

The payload keys and values are the wire contract in [`pam-native.idl.json`](pam-native.idl.json).

**On a device:**

- **Android:** the API only answers apps installed or updated by Google Play. Anything else gets `APP_NOT_OWNED`, unless the device's Google account is a [license tester](https://developer.android.com/google/play/age-signals/test-age-signals-api#testing-with-license-testers) and the package name matches your Play Console app, which lets debug builds reach the live API.
- **iOS:** use the Declared Age Range sandbox scenarios in the device's Developer settings or App Store Connect ([testing age assurance](https://developer.apple.com/documentation/storekit/testing-age-assurance-in-sandbox)).

**This repository's CI** checks the Android flow with Google's `FakeAgeSignalsManager`, runs the Declared Age Range mapping contracts on macOS with Xcode 26.0.1, 26.2, 26.4.1 and 26.6, compiles the iOS module with Xcode 16.4, 26.2, 26.4.1 and 26.6, checks that every Declared Age Range symbol is weakly linked, and runs a smoke binary on iOS 18.6 and 26.2 simulators.

<a id="platform-support"></a>
## <picture><img src=".github/assets/icons/grid.svg" width="22" height="22" alt=""></picture> Platform support

| Platform | Support | Notes |
| --- | --- | --- |
| Android | API 26+ | `com.google.android.play:age-signals:0.0.6` (beta API); the app must come from Google Play |
| iOS | 15.0+ (answers on 26+) | Declared Age Range is weakly linked, so the app still launches on iOS 15 to 18 and answers `unsupported` there |
| PAM Native | 1.55.0 to < 2.0.0 | From `pam-native.plugin.json`; PHP 8.5+ |

Required PAM Native capabilities: `runtime.modules.v1`, `wire.binary.v1`. Out of scope for 0.1.0: significant change approval (`significantChangeStatus`, `SignificantUpdateAction`) and Google Play's `installId`.

<a id="evaluated-packages"></a>
## <picture><img src=".github/assets/icons/book.svg" width="22" height="22" alt=""></picture> Evaluated packages

| Package | Version and date | License | Used? |
| --- | --- | --- | --- |
| [`com.google.android.play:age-signals`](https://developer.android.com/google/play/age-signals/overview) | 0.0.6, 2026-11-19 (Google Maven) | Android Software Development Kit License | **Yes**, the official API. It pulls `play-services-basement` 18.9.0, `play-services-tasks` 18.2.0 (the app's build may resolve a newer one), Play Core `core-common` 2.0.4 and AndroidX core and fragment. Gradle resolves it in the app's build; this repository does not redistribute it. Its `testing` package ships `FakeAgeSignalsManager`, used by the unit tests |
| [Declared Age Range](https://developer.apple.com/documentation/declaredagerange) | iOS 26.0+ | Apple SDK | **Yes**, Apple's system framework; nothing to download |
| [`expo-age-range`](https://github.com/expo/expo/tree/main/packages/expo-age-range) | 58.0.3, 2026-11-11 (npm, 197k downloads a week) | MIT | No: an Expo module for React Native. It was read to compare how the iOS 26.2 and 26.5 declaration values are handled |
| [`jeffersongoncalves/laravel-lgpd-minors`](https://packagist.org/packages/jeffersongoncalves/laravel-lgpd-minors) | 1.0.0, 2026-11-17 (281 downloads) | MIT | No: it keeps age assurance results on a Laravel server and does not read the stores. It can complement this plugin on your backend |

Packagist searches for "age signals", "age range", "declared age" and "eca digital" found no package that reads the app stores' age range, so this plugin is a thin adapter over the two official APIs.

<a id="docs"></a>
## <picture><img src=".github/assets/icons/book.svg" width="22" height="22" alt=""></picture> Docs

- [Google Play Age Signals API](https://developer.android.com/google/play/age-signals/overview)
- [Declared Age Range](https://developer.apple.com/documentation/declaredagerange)
- [PAM Native overview](https://pamphp.com/native/overview/)
- [Changelog](CHANGELOG.md)
- [Report an issue](https://github.com/push-in/pam-native-age-range/issues)

<a id="pam-ecosystem"></a>
## <picture><img src=".github/assets/icons/plug.svg" width="22" height="22" alt=""></picture> Part of the PAM ecosystem

<p align="center"><picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/assets/pam-wordmark-dark.svg">
  <img src=".github/assets/pam-wordmark-light.svg" height="56" alt="PAM">
</picture></p>

PAM runs PHP natively on servers, desktops and phones. This repository is one piece of it.

| [**PAM**](https://github.com/push-in/pam) | [**PAM Desktop**](https://github.com/push-in/pam-desktop) | [**PAM Native**](https://github.com/push-in/pam-native) | [**Ecosystem**](https://github.com/push-in/pam#ecosystem) |
| --- | --- | --- | --- |
| the runtime and CLI | native desktop apps in PHP | native Android and iOS apps in PHP | every official package and plugin |

<sub>Docs: [pamphp.com](https://pamphp.com/introduction/) · [Issues](https://github.com/push-in/pam-native-age-range/issues)</sub>

<p align="center"><sub><a href="LICENSE">Apache License 2.0</a> · Made in Brazil by Pushin</sub></p>
