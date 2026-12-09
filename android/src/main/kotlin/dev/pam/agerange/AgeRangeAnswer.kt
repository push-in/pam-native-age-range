package dev.pam.agerange

import dev.pam.nativeapp.protocol.WireMap
import dev.pam.nativeapp.protocol.WireValue

/** The module's answer, in the wire values of pam-native.idl.json. */
internal data class AgeRangeAnswer(
    val status: Status,
    val lower: Int? = null,
    val upper: Int? = null,
    val source: Source? = null,
    val mandatory: Boolean = false,
    val error: String? = null,
) {
    enum class Status(val wire: Long) {
        SHARED(1),
        DECLINED(2),
        VERIFICATION_REQUIRED(3),
        UNAVAILABLE(4),
    }

    enum class Source(val wire: Long) {
        SELF_DECLARED(1),
        GUARDIAN(2),
        VERIFIED(3),
    }

    fun encode(): ByteArray = WireMap.encode(
        buildMap {
            put("status", WireValue.Integer(status.wire))
            put("mandatory", WireValue.Flag(mandatory))
            lower?.let { put("lower", WireValue.Integer(it.toLong())) }
            upper?.let { put("upper", WireValue.Integer(it.toLong())) }
            source?.let { put("source", WireValue.Integer(it.wire)) }
            error?.let { put("error", WireValue.Text(it)) }
        },
    )

    companion object {
        /** Plugin reasons, the AgeRange::ERROR_* constants in PHP. */
        const val NO_SCREEN = "noScreen"
        const val NO_RANGE = "noRange"
        const val UNEXPECTED = "unexpectedError"

        fun unavailable(error: String, mandatory: Boolean = false) =
            AgeRangeAnswer(Status.UNAVAILABLE, mandatory = mandatory, error = error)

        /** A shared range must at least have a lower bound the upper bound does not undercut. */
        fun shared(lower: Int?, upper: Int?, source: Source?, mandatory: Boolean): AgeRangeAnswer =
            if (lower == null || lower < 0 || (upper != null && upper < lower)) {
                unavailable(NO_RANGE, mandatory)
            } else {
                AgeRangeAnswer(Status.SHARED, lower, upper, source, mandatory)
            }
    }
}
