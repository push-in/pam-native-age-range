package dev.pam.agerange

import android.app.Activity
import com.google.android.play.agesignals.AgeSignalsAccessResult
import com.google.android.play.agesignals.AgeSignalsException
import com.google.android.play.agesignals.AgeSignalsResult
import com.google.android.play.agesignals.ApplicableAgeFeaturesResult
import com.google.android.play.agesignals.model.AgeRangeSource
import com.google.android.play.agesignals.model.AgeSignalsErrorCode
import com.google.android.play.agesignals.model.AgeSignalsStatus
import com.google.android.play.agesignals.model.ApplicableAgeFeature
import com.google.android.play.agesignals.testing.FakeAgeSignalsManager
import dev.pam.agerange.AgeRangeAnswer.Source
import dev.pam.agerange.AgeRangeAnswer.Status
import org.junit.Assert.assertEquals
import org.junit.Test

/** The Play Age Signals flow against Google's own FakeAgeSignalsManager (SDK 0.0.6). */
class AgeSignalsFlowTest {
    private val play = FakeAgeSignalsManager()

    private fun request(): List<AgeRangeAnswer> {
        val answers = mutableListOf<AgeRangeAnswer>()
        AgeSignalsFlow(play) { it.run() }.request(Activity()) { answers += it }
        return answers
    }

    private fun features(vararg features: Int) =
        play.setNextApplicableAgeFeaturesResult(ApplicableAgeFeaturesResult.builder().setFeatures(features.toSet()).build())

    private fun access(status: Int?) =
        play.setNextAgeSignalsAccessResult(AgeSignalsAccessResult.builder().setAgeSignalsStatus(status).build())

    private fun signals(source: Int?, lower: Int?, upper: Int?) = play.setNextAgeSignalsResult(
        AgeSignalsResult.builder().setAgeRangeSource(source).setAgeLower(lower).setAgeUpper(upper).build(),
    )

    @Test
    fun aSupervisedTeenWhereSharingIsMandatory() {
        features(ApplicableAgeFeature.MANDATORY_SHARING)
        access(AgeSignalsStatus.SHARED)
        signals(AgeRangeSource.TIER_B, 13, 15)

        assertEquals(listOf(AgeRangeAnswer(Status.SHARED, 13, 15, Source.GUARDIAN, mandatory = true)), request())
    }

    @Test
    fun aVerifiedAdultGetsTheOpenHighestBand() {
        features()
        access(AgeSignalsStatus.SHARED)
        signals(AgeRangeSource.TIER_D, 18, null)

        assertEquals(listOf(AgeRangeAnswer(Status.SHARED, 18, null, Source.VERIFIED)), request())
    }

    @Test
    fun theYoungestBandStartsAtZero() {
        features()
        access(AgeSignalsStatus.SHARED)
        signals(AgeRangeSource.TIER_A, 0, 12)

        assertEquals(listOf(AgeRangeAnswer(Status.SHARED, 0, 12, Source.SELF_DECLARED)), request())
    }

    @Test
    fun everyPlayTierMapsToASource() {
        assertEquals(Source.SELF_DECLARED, AgeSignalsFlow.source(AgeRangeSource.TIER_A))
        assertEquals(Source.GUARDIAN, AgeSignalsFlow.source(AgeRangeSource.TIER_B))
        assertEquals(Source.VERIFIED, AgeSignalsFlow.source(AgeRangeSource.TIER_C))
        assertEquals(Source.VERIFIED, AgeSignalsFlow.source(AgeRangeSource.TIER_D))
        assertEquals(null, AgeSignalsFlow.source(AgeRangeSource.UNSPECIFIED))
        assertEquals(null, AgeSignalsFlow.source(null))
        assertEquals(null, AgeSignalsFlow.source(5))
    }

    @Test
    fun aSharedRangeWithoutASourceKeepsItNull() {
        features()
        access(AgeSignalsStatus.SHARED)
        signals(null, 16, 17)

        assertEquals(listOf(AgeRangeAnswer(Status.SHARED, 16, 17, null)), request())
    }

    @Test
    fun notSharedIsDeclined() {
        features()
        access(AgeSignalsStatus.NOT_SHARED)

        assertEquals(listOf(AgeRangeAnswer(Status.DECLINED)), request())
    }

    @Test
    fun verificationRequiredKeepsTheMandatoryFlag() {
        features(ApplicableAgeFeature.MANDATORY_SHARING)
        access(AgeSignalsStatus.VERIFICATION_REQUIRED)

        assertEquals(listOf(AgeRangeAnswer(Status.VERIFICATION_REQUIRED, mandatory = true)), request())
    }

    @Test
    fun aNetworkErrorWhileReadingTheSignalsIsUnavailable() {
        features(ApplicableAgeFeature.MANDATORY_SHARING)
        access(AgeSignalsStatus.SHARED)
        play.setNextAgeSignalsException(AgeSignalsException(AgeSignalsErrorCode.NETWORK_ERROR))

        assertEquals(listOf(AgeRangeAnswer.unavailable("NETWORK_ERROR", mandatory = true)), request())
    }

    @Test
    fun anErrorOnTheFeaturesCheckStopsBeforeThePrompt() {
        play.setNextApplicableAgeFeaturesException(AgeSignalsException(AgeSignalsErrorCode.PLAY_STORE_NOT_FOUND))
        // Access would be SHARED, but the flow must not reach it without knowing whether sharing is mandatory.
        access(AgeSignalsStatus.SHARED)
        signals(AgeRangeSource.TIER_A, 18, null)

        assertEquals(listOf(AgeRangeAnswer.unavailable("PLAY_STORE_NOT_FOUND")), request())
    }

    @Test
    fun anAppNotInstalledFromPlayIsUnavailable() {
        features()
        play.setNextRequestAgeSignalsAccessException(AgeSignalsException(AgeSignalsErrorCode.APP_NOT_OWNED))

        assertEquals(listOf(AgeRangeAnswer.unavailable("APP_NOT_OWNED")), request())
    }

    @Test
    fun anUnspecifiedAccessStatusIsUnavailable() {
        features()
        access(AgeSignalsStatus.UNSPECIFIED)

        assertEquals(listOf(AgeRangeAnswer.unavailable(AgeSignalsFlow.UNSPECIFIED)), request())
    }

    @Test
    fun sharedWithoutBoundsIsNoRange() {
        features()
        access(AgeSignalsStatus.SHARED)
        signals(AgeRangeSource.TIER_A, null, null)

        assertEquals(listOf(AgeRangeAnswer.unavailable(AgeRangeAnswer.NO_RANGE)), request())
    }

    @Test
    fun errorCodesKeepTheirPlayNames() {
        assertEquals("CLIENT_TRANSIENT_ERROR", AgeSignalsFlow.errorName(AgeSignalsException(AgeSignalsErrorCode.CLIENT_TRANSIENT_ERROR)))
        assertEquals("INTERNAL_ERROR", AgeSignalsFlow.errorName(AgeSignalsException(AgeSignalsErrorCode.INTERNAL_ERROR)))
        assertEquals("AgeSignalsErrorCode.-42", AgeSignalsFlow.errorName(AgeSignalsException(-42)))
        assertEquals(AgeRangeAnswer.UNEXPECTED, AgeSignalsFlow.errorName(IllegalStateException("boom")))
        assertEquals(AgeRangeAnswer.UNEXPECTED, AgeSignalsFlow.errorName(null))
    }
}
