// Contract tests for the iOS answer mapping, built with swiftc on macOS 26 (the
// DeclaredAgeRange mappings) and on any Swift toolchain (the portable part):
//   xcrun swiftc -swift-version 5 -target arm64-apple-macos26.0 \
//     ios/Sources/AgeRangeAnswer.swift ios/Sources/AgeRangeStore.swift tests/ios-contracts/main.swift
import Foundation
#if canImport(DeclaredAgeRange)
import DeclaredAgeRange
#endif

var failures = 0
var checks = 0

func expect<T: Equatable>(_ actual: T, _ expected: T, _ what: String, line: Int = #line) {
    checks += 1
    if actual != expected {
        failures += 1
        print("FAIL line \(line), \(what): expected \(expected), got \(actual)")
    }
}

// Shared ranges: iOS leaves lowerBound nil below the lowest gate.
expect(
    AgeRangeAnswer.shared(lowerBound: nil, upperBound: 12, source: .guardian, mandatory: true),
    AgeRangeAnswer(status: .shared, lower: 0, upper: 12, source: .guardian, mandatory: true),
    "the youngest band starts at 0"
)
expect(
    AgeRangeAnswer.shared(lowerBound: 13, upperBound: 15, source: .selfDeclared, mandatory: false),
    AgeRangeAnswer(status: .shared, lower: 13, upper: 15, source: .selfDeclared),
    "a closed band"
)
expect(
    AgeRangeAnswer.shared(lowerBound: 18, upperBound: nil, source: nil, mandatory: false),
    AgeRangeAnswer(status: .shared, lower: 18),
    "the open highest band, without a source"
)
expect(AgeRangeAnswer.shared(lowerBound: nil, upperBound: nil, source: nil, mandatory: true), .unavailable("noRange", mandatory: true), "no bounds")
expect(AgeRangeAnswer.shared(lowerBound: 16, upperBound: 13, source: nil, mandatory: false), .unavailable("noRange"), "inverted bounds")
expect(AgeRangeAnswer.shared(lowerBound: -1, upperBound: nil, source: nil, mandatory: false), .unavailable("noRange"), "negative lower bound")
expect(AgeRangeAnswer.declined(mandatory: true), AgeRangeAnswer(status: .declined, mandatory: true), "declined")

// Wire values of pam-native.idl.json.
expect([AgeRangeAnswer.Status.shared, .declined, .verificationRequired, .unavailable].map(\.rawValue), [1, 2, 3, 4], "status values")
expect([AgeRangeAnswer.Source.selfDeclared, .guardian, .verified].map(\.rawValue), [1, 2, 3], "source values")
expect(
    [AgeRangeAnswer.unsupported, AgeRangeAnswer.noScreen, AgeRangeAnswer.noRange],
    ["unsupported", "noScreen", "noRange"],
    "the plugin reasons PHP names in AgeRange::ERROR_*"
)

// Age gates as AgeRange::request() sends them.
let gates = AgeGates([13, 16, 18])
expect(gates.map { [$0.first, $0.second, $0.third] }, [13, 16, 18], "three gates")
expect(AgeGates([18, nil, nil]).map { [$0.first, $0.second, $0.third] }, [18, nil, nil], "one gate")
expect(AgeGates([2, 4, nil]).map { [$0.first, $0.second, $0.third] }, [2, 4, nil], "two gates")
for invalid: [Int64?] in [[nil, nil, nil], [nil, 13, nil], [13, nil, 18], [13, 14, nil], [1, nil, nil], [16, 13, nil], [13, 16], [13, 16, 18, 21], [Int64.max, nil, nil]] {
    expect(AgeGates(invalid) == nil, true, "invalid gates \(invalid)")
}

#if canImport(DeclaredAgeRange)
if #available(macOS 26.0, iOS 26.0, *) {
    expect(AgeRangeStore.source(nil), nil, "no declaration")
    expect(AgeRangeStore.source(.selfDeclared), .selfDeclared, "selfDeclared")
    expect(AgeRangeStore.source(.guardianDeclared), .guardian, "guardianDeclared")
    // Building a newer case needs its OS version (matching one in a switch
    // does not), so these run on macOS 26.5+ runners and fail loudly elsewhere.
    #if compiler(>=6.3.2)
    if #available(macOS 26.5, iOS 26.5, *) {
        expect(AgeRangeStore.source(.confirmed), .verified, "confirmed (iOS 26.5 SDK)")
    } else {
        failures += 1
        print("FAIL: building .confirmed needs macOS 26.5 or later")
    }
    #endif
    #if compiler(>=6.2.3)
    if #available(macOS 26.2, iOS 26.2, *) {
        let checked: [AgeRangeService.AgeRangeDeclaration] = [
            .paymentChecked, .governmentIDChecked, .checkedByOtherMethod,
            .guardianPaymentChecked, .guardianGovernmentIDChecked, .guardianCheckedByOtherMethod,
        ]
        for declaration in checked {
            expect(AgeRangeStore.source(declaration), .verified, "\(declaration) (iOS 26.2 SDK)")
        }
    } else {
        failures += 1
        print("FAIL: building the ...Checked declarations needs macOS 26.2 or later")
    }
    #endif
    expect(AgeRangeStore.answer(.declinedSharing, mandatory: true), .declined(mandatory: true), "declinedSharing")
    expect(AgeRangeStore.answer(AgeRangeService.Error.notAvailable, mandatory: false), .unavailable("notAvailable"), "notAvailable")
    expect(AgeRangeStore.answer(AgeRangeService.Error.invalidRequest, mandatory: true), .unavailable("invalidRequest", mandatory: true), "invalidRequest")
    expect(AgeRangeStore.answer(CocoaError(.fileNoSuchFile), mandatory: false), .unavailable("unexpectedError"), "an unrelated error")
} else {
    failures += 1
    print("FAIL: run these contracts on macOS 26 or later")
}
#elseif os(macOS) || os(iOS)
failures += 1
print("FAIL: this SDK has no DeclaredAgeRange; build with Xcode 26 or later")
#else
print("DeclaredAgeRange mappings skipped: the framework exists only on Apple platforms")
#endif

print("\(checks - failures) of \(checks) checks passed")
exit(failures == 0 ? 0 : 1)
