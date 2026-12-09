# Changelog

All notable changes to this package are documented here. This project follows
[Semantic Versioning](https://semver.org/).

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
