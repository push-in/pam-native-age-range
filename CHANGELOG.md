# Changelog

All notable changes to this package are documented here. This project follows
[Semantic Versioning](https://semver.org/).

## Unreleased

### Changed

- `AgeRange::request()` returns `Thenable<AgeRangeResult>`, so PHPStan
  accepts `->then(function (AgeRangeResult $range) { ... })`, the README's
  example, and checks the callback's type. Requires PAM Native 1.58
  (`composer.json` and `pam-native.plugin.json`), where `Thenable` became
  generic. PHPDoc only: no runtime change.

## 0.1.0 - 2026-12-09

### Added

- `AgeRange::request()`: the person's age range from Google Play Age Signals
  0.0.6 on Android and Declared Age Range on iOS 26+, as an `AgeRangeResult`
  (`status`, `lower`, `upper`, `source`, `mandatory`, `error`).
- `AgeRangeStatus` (`Shared`, `Declined`, `VerificationRequired`,
  `Unavailable`) and `AgeRangeSource` (`SelfDeclared`, `Guardian`, `Verified`).
- Store errors resolve as `Unavailable` with the store's error name, or with a
  plugin reason (`AgeRange::ERROR_*`: `unsupported`, `noScreen`, `noRange`,
  `invalidResponse`, `unexpectedError`); calls with the same age gates share
  one request while it waits.
- iOS: the `com.apple.developer.declared-age-range` entitlement, and weak
  linking so apps keep launching on iOS 15 to 18.
