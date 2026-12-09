import Foundation

/// The module's answer, in the wire values of pam-native.idl.json.
struct AgeRangeAnswer: Equatable {
    enum Status: Int64 {
        case shared = 1
        case declined = 2
        case verificationRequired = 3
        case unavailable = 4
    }

    enum Source: Int64 {
        case selfDeclared = 1
        case guardian = 2
        case verified = 3
    }

    /// Plugin reasons, the AgeRange::ERROR_* constants in PHP.
    static let unsupported = "unsupported"
    static let noScreen = "noScreen"
    static let noRange = "noRange"
    static let invalidRequest = "invalidRequest"
    static let unexpected = "unexpectedError"

    var status: Status
    var lower: Int?
    var upper: Int?
    var source: Source?
    var mandatory = false
    var error: String?

    static func declined(mandatory: Bool) -> AgeRangeAnswer {
        AgeRangeAnswer(status: .declined, mandatory: mandatory)
    }

    static func unavailable(_ error: String, mandatory: Bool = false) -> AgeRangeAnswer {
        AgeRangeAnswer(status: .unavailable, mandatory: mandatory, error: error)
    }

    /// A shared range. Declared Age Range leaves `lowerBound` nil below the
    /// lowest age gate, so that band starts at 0, as Google Play reports it.
    static func shared(lowerBound: Int?, upperBound: Int?, source: Source?, mandatory: Bool) -> AgeRangeAnswer {
        guard let lower = lowerBound ?? (upperBound == nil ? nil : 0), lower >= 0, upperBound.map({ $0 >= lower }) ?? true else {
            return .unavailable(noRange, mandatory: mandatory)
        }
        return AgeRangeAnswer(status: .shared, lower: lower, upper: upperBound, source: source, mandatory: mandatory)
    }
}

/// The iOS age gates AgeRange::request() sends as gate1, gate2 and gate3:
/// ascending, the first at least 2, each at least 2 above the previous.
struct AgeGates: Equatable {
    let first: Int
    let second: Int?
    let third: Int?

    init?(_ gates: [Int64?]) {
        guard gates.count == 3, let first = gates[0], gates[1] != nil || gates[2] == nil else { return nil }
        var previous: Int64 = 0
        for gate in gates.compactMap({ $0 }) {
            guard gate - previous >= 2, gate <= Int64(Int32.max) else { return nil }
            previous = gate
        }
        self.first = Int(first)
        second = gates[1].map { Int($0) }
        third = gates[2].map { Int($0) }
    }
}
