import Foundation
#if canImport(DeclaredAgeRange)
import DeclaredAgeRange

/// Declared Age Range answers in the plugin's terms. APIs newer than iOS 26.0
/// are compiled only with the Xcode whose SDK declares them: Xcode 26.2
/// (Swift 6.2.3, iOS 26.2 SDK), 26.4 (Swift 6.3) and 26.5 (Swift 6.3.2).
@available(iOS 26.0, macOS 26.0, *)
enum AgeRangeStore {
    /// Whether the App Store says this person must share their age range:
    /// `requiredRegulatoryFeatures` on iOS 26.4+, `isEligibleForAgeFeatures`
    /// (a region that requires age assurance) on 26.2 and 26.3, and false
    /// before, when iOS does not tell.
    static func mandatory() async throws -> Bool {
        #if compiler(>=6.3)
        if #available(iOS 26.4, macOS 26.4, *) {
            return try await AgeRangeService.shared.requiredRegulatoryFeatures.contains(.declaredAgeRangeRequired)
        }
        #endif
        #if compiler(>=6.2.3)
        if #available(iOS 26.2, macOS 26.2, *) {
            return try await AgeRangeService.shared.isEligibleForAgeFeatures
        }
        #endif
        return false
    }

    static func answer(_ response: AgeRangeService.Response, mandatory: Bool) -> AgeRangeAnswer {
        switch response {
        case .declinedSharing:
            return .declined(mandatory: mandatory)
        case let .sharing(range):
            return .shared(
                lowerBound: range.lowerBound,
                upperBound: range.upperBound,
                source: source(range.ageRangeDeclaration),
                mandatory: mandatory
            )
        @unknown default:
            return .unavailable(AgeRangeAnswer.unexpected, mandatory: mandatory)
        }
    }

    static func answer(_ error: Error, mandatory: Bool) -> AgeRangeAnswer {
        .unavailable(errorName(error), mandatory: mandatory)
    }

    static func source(_ declaration: AgeRangeService.AgeRangeDeclaration?) -> AgeRangeAnswer.Source? {
        guard let declaration else { return nil }
        switch declaration {
        case .selfDeclared:
            return .selfDeclared
        case .guardianDeclared:
            return .guardian
        #if compiler(>=6.3.2)
        case .confirmed:
            return .verified
        #endif
        #if compiler(>=6.2.3)
        // iOS 26.2 to 26.4 report how the age was checked; iOS 26.5
        // deprecated these six in favor of `confirmed`.
        case .paymentChecked, .governmentIDChecked, .checkedByOtherMethod,
             .guardianPaymentChecked, .guardianGovernmentIDChecked, .guardianCheckedByOtherMethod:
            return .verified
        #endif
        @unknown default:
            // Newer than the SDK this app was built with: not a value to guess.
            return nil
        }
    }

    /// The AgeRangeService.Error case name. Cases newer than the SDK this
    /// app was built with (iOS 27 added network, declinedOnboarding and
    /// invalidAccount) keep their error code.
    static func errorName(_ error: Error) -> String {
        guard let error = error as? AgeRangeService.Error else { return AgeRangeAnswer.unexpected }
        switch error {
        case .notAvailable:
            return "notAvailable"
        case .invalidRequest:
            return "invalidRequest"
        @unknown default:
            return "AgeRangeService.Error.\((error as NSError).code)"
        }
    }
}
#endif
