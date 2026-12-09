package dev.pam.agerange

import dev.pam.agerange.AgeRangeAnswer.Source
import dev.pam.agerange.AgeRangeAnswer.Status
import dev.pam.nativeapp.protocol.WireMap
import dev.pam.nativeapp.protocol.WireValue
import org.junit.Assert.assertEquals
import org.junit.Test

/** The wire map PHP decodes (pam-native.idl.json): absent keys, never zero placeholders. */
class AgeRangeAnswerTest {
    @Test
    fun aSharedRangeCarriesItsBoundsAndSource() {
        val wire = WireMap.decode(AgeRangeAnswer(Status.SHARED, 13, 15, Source.GUARDIAN, mandatory = true).encode())

        assertEquals(
            mapOf(
                "lower" to WireValue.Integer(13),
                "mandatory" to WireValue.Flag(true),
                "source" to WireValue.Integer(2),
                "status" to WireValue.Integer(1),
                "upper" to WireValue.Integer(15),
            ),
            wire,
        )
    }

    @Test
    fun theOpenBandAndUnknownSourceAreLeftOut() {
        val wire = WireMap.decode(AgeRangeAnswer(Status.SHARED, 18, null, null).encode())

        assertEquals(
            mapOf("lower" to WireValue.Integer(18), "mandatory" to WireValue.Flag(false), "status" to WireValue.Integer(1)),
            wire,
        )
    }

    @Test
    fun anUnavailableAnswerNamesItsError() {
        val wire = WireMap.decode(AgeRangeAnswer.unavailable("NETWORK_ERROR", mandatory = true).encode())

        assertEquals(
            mapOf("error" to WireValue.Text("NETWORK_ERROR"), "mandatory" to WireValue.Flag(true), "status" to WireValue.Integer(4)),
            wire,
        )
    }

    @Test
    fun wireValuesMatchTheIdl() {
        assertEquals(listOf(1L, 2L, 3L, 4L), Status.entries.map { it.wire })
        assertEquals(listOf(1L, 2L, 3L), Source.entries.map { it.wire })
    }

    @Test
    fun boundsThatCannotBeARangeAreNoRange() {
        assertEquals(AgeRangeAnswer.unavailable(AgeRangeAnswer.NO_RANGE), AgeRangeAnswer.shared(null, 12, null, false))
        assertEquals(AgeRangeAnswer.unavailable(AgeRangeAnswer.NO_RANGE), AgeRangeAnswer.shared(16, 13, null, false))
        assertEquals(AgeRangeAnswer.unavailable(AgeRangeAnswer.NO_RANGE, true), AgeRangeAnswer.shared(-1, null, null, true))
    }
}
