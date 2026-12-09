import Foundation
import PamNative
import UIKit
#if canImport(DeclaredAgeRange)
import DeclaredAgeRange
#endif

/// The `age-range` module behind AgeRange::request() on iOS: Declared Age
/// Range (iOS 26+). Earlier iOS versions, and apps built with an SDK older
/// than iOS 26's, answer `unsupported`. Nothing runs until PHP asks, and the
/// answer goes only to the caller.
public final class AgeRangeModule: NativeModule, @unchecked Sendable {
    public init() {}

    public func invoke(method: String, payload: Data, completion: @escaping ModuleCompletion) {
        guard method == "request" else {
            completion(.failure, Data("Unknown age-range method \(method)".utf8))
            return
        }
        let gates: AgeGates?
        do {
            let values = try WireMap.decode(payload)
            gates = AgeGates(["gate1", "gate2", "gate3"].map { key -> Int64? in
                if case let .integer(value)? = values[key] { return value }
                return nil
            })
        } catch {
            completion(.failure, Data("Invalid age-range payload".utf8))
            return
        }
        Task { @MainActor in
            let answer = await Self.request(gates)
            do {
                completion(.success, try Self.encode(answer))
            } catch {
                completion(.failure, Data("Cannot encode the age range answer".utf8))
            }
        }
    }

    @MainActor
    private static func request(_ gates: AgeGates?) async -> AgeRangeAnswer {
        #if canImport(DeclaredAgeRange)
        guard #available(iOS 26.0, *) else { return .unavailable(AgeRangeAnswer.unsupported) }
        guard let gates else { return .unavailable(AgeRangeAnswer.invalidRequest) }
        let mandatory: Bool
        do {
            mandatory = try await AgeRangeStore.mandatory()
        } catch {
            return AgeRangeStore.answer(error, mandatory: false)
        }
        guard let presenter = presenter() else { return .unavailable(AgeRangeAnswer.noScreen, mandatory: mandatory) }
        do {
            let response = try await AgeRangeService.shared.requestAgeRange(
                ageGates: gates.first,
                gates.second,
                gates.third,
                in: presenter
            )
            return AgeRangeStore.answer(response, mandatory: mandatory)
        } catch {
            return AgeRangeStore.answer(error, mandatory: mandatory)
        }
        #else
        return .unavailable(AgeRangeAnswer.unsupported)
        #endif
    }

    @MainActor
    private static func presenter() -> UIViewController? {
        let scenes = UIApplication.shared.connectedScenes.compactMap { $0 as? UIWindowScene }
        var controller = scenes.flatMap(\.windows).first(where: \.isKeyWindow)?.rootViewController
            ?? scenes.flatMap(\.windows).first(where: { !$0.isHidden })?.rootViewController
        while let presented = controller?.presentedViewController, !presented.isBeingDismissed {
            controller = presented
        }
        return controller
    }

    private static func encode(_ answer: AgeRangeAnswer) throws -> Data {
        var values: [String: WireValue] = [
            "status": .integer(answer.status.rawValue),
            "mandatory": .flag(answer.mandatory),
        ]
        if let lower = answer.lower { values["lower"] = .integer(Int64(lower)) }
        if let upper = answer.upper { values["upper"] = .integer(Int64(upper)) }
        if let source = answer.source { values["source"] = .integer(source.rawValue) }
        if let error = answer.error { values["error"] = .text(error) }
        return try WireMap.encode(values)
    }
}
