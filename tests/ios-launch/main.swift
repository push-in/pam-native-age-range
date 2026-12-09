// Launch smoke for CI: built for the iOS simulator with deployment target 15.0
// (as the generated host) and run with `simctl spawn` on iOS 18.6, where
// DeclaredAgeRange does not exist, and on iOS 26.2. A strong link to the
// framework would kill this process at launch on 18.6.
import Foundation
#if canImport(DeclaredAgeRange)
import DeclaredAgeRange
#endif

let finished = DispatchSemaphore(value: 0)
var outcome = "no answer"

Task {
    #if canImport(DeclaredAgeRange)
    if #available(iOS 26.0, *) {
        // The real API without an app around it: any answer or error proves
        // the symbols resolved; only a crash fails the job.
        do {
            outcome = "declared-age-range: mandatory=\(try await AgeRangeStore.mandatory())"
        } catch {
            outcome = "declared-age-range: \(AgeRangeStore.answer(error, mandatory: false).error ?? "")"
        }
    } else {
        outcome = AgeRangeAnswer.unsupported
    }
    #else
    outcome = "built without DeclaredAgeRange"
    #endif
    finished.signal()
}

if finished.wait(timeout: .now() + 60) == .timedOut {
    outcome = "declared-age-range: no answer within 60 s"
}
print(outcome)
