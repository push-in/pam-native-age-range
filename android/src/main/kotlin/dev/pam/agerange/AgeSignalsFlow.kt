package dev.pam.agerange

import android.app.Activity
import com.google.android.gms.common.api.ApiException
import com.google.android.gms.tasks.Task
import com.google.android.play.agesignals.AgeSignalsAccessRequest
import com.google.android.play.agesignals.AgeSignalsException
import com.google.android.play.agesignals.AgeSignalsManager
import com.google.android.play.agesignals.AgeSignalsRequest
import com.google.android.play.agesignals.ApplicableAgeFeaturesRequest
import com.google.android.play.agesignals.model.AgeRangeSource
import com.google.android.play.agesignals.model.AgeSignalsErrorCode
import com.google.android.play.agesignals.model.AgeSignalsStatus
import com.google.android.play.agesignals.model.ApplicableAgeFeature
import java.util.concurrent.Executor
import java.util.concurrent.atomic.AtomicBoolean

/**
 * Google Play's documented order: the applicable age features (is sharing
 * mandatory for this person?), then access (Play may show its own prompt on
 * [Activity]), then the signals once access is SHARED. Every Play error
 * becomes an UNAVAILABLE answer named after its AgeSignalsErrorCode. The
 * answer callback runs exactly once, on [executor].
 */
internal class AgeSignalsFlow(
    private val manager: AgeSignalsManager,
    private val executor: Executor,
) {
    fun request(activity: Activity, onAnswer: (AgeRangeAnswer) -> Unit) {
        val answered = AtomicBoolean(false)
        val done: (AgeRangeAnswer) -> Unit = { answer -> if (answered.compareAndSet(false, true)) onAnswer(answer) }
        manager.getApplicableAgeFeatures(ApplicableAgeFeaturesRequest.builder().build()).then(done, mandatory = false) { features ->
            val mandatory = ApplicableAgeFeature.MANDATORY_SHARING in features.features()
            val access = AgeSignalsAccessRequest.builder().setActivity(activity).build()
            manager.requestAgeSignalsAccess(access).then(done, mandatory) { result ->
                when (result.ageSignalsStatus()) {
                    AgeSignalsStatus.SHARED -> manager.checkAgeSignals(AgeSignalsRequest.builder().build()).then(done, mandatory) { signals ->
                        done(AgeRangeAnswer.shared(signals.ageLower(), signals.ageUpper(), source(signals.ageRangeSource()), mandatory))
                    }
                    AgeSignalsStatus.NOT_SHARED -> done(AgeRangeAnswer(AgeRangeAnswer.Status.DECLINED, mandatory = mandatory))
                    AgeSignalsStatus.VERIFICATION_REQUIRED ->
                        done(AgeRangeAnswer(AgeRangeAnswer.Status.VERIFICATION_REQUIRED, mandatory = mandatory))
                    else -> done(AgeRangeAnswer.unavailable(UNSPECIFIED, mandatory))
                }
            }
        }
    }

    private fun <T : Any> Task<T>.then(done: (AgeRangeAnswer) -> Unit, mandatory: Boolean, next: (T) -> Unit) {
        addOnCompleteListener(executor) { task ->
            val value = if (task.isSuccessful) task.result else null
            if (value == null) {
                done(AgeRangeAnswer.unavailable(errorName(task.exception), mandatory))
                return@addOnCompleteListener
            }
            try {
                next(value)
            } catch (error: RuntimeException) {
                // A Play result outside its documented shape must not crash the app.
                done(AgeRangeAnswer.unavailable(AgeRangeAnswer.UNEXPECTED, mandatory))
            }
        }
    }

    companion object {
        /** Access status Play did not specify (UNSPECIFIED, null or a value this version does not know). */
        const val UNSPECIFIED = "UNSPECIFIED"

        private val ERROR_NAMES = mapOf(
            AgeSignalsErrorCode.API_NOT_AVAILABLE to "API_NOT_AVAILABLE",
            AgeSignalsErrorCode.PLAY_STORE_NOT_FOUND to "PLAY_STORE_NOT_FOUND",
            AgeSignalsErrorCode.NETWORK_ERROR to "NETWORK_ERROR",
            AgeSignalsErrorCode.PLAY_SERVICES_NOT_FOUND to "PLAY_SERVICES_NOT_FOUND",
            AgeSignalsErrorCode.CANNOT_BIND_TO_SERVICE to "CANNOT_BIND_TO_SERVICE",
            AgeSignalsErrorCode.PLAY_STORE_VERSION_OUTDATED to "PLAY_STORE_VERSION_OUTDATED",
            AgeSignalsErrorCode.PLAY_SERVICES_VERSION_OUTDATED to "PLAY_SERVICES_VERSION_OUTDATED",
            AgeSignalsErrorCode.CLIENT_TRANSIENT_ERROR to "CLIENT_TRANSIENT_ERROR",
            AgeSignalsErrorCode.APP_NOT_OWNED to "APP_NOT_OWNED",
            AgeSignalsErrorCode.SDK_VERSION_OUTDATED to "SDK_VERSION_OUTDATED",
            AgeSignalsErrorCode.DEVICE_NOT_SUPPORTED to "DEVICE_NOT_SUPPORTED",
            AgeSignalsErrorCode.INTERNAL_ERROR to "INTERNAL_ERROR",
        )

        fun source(tier: Int?): AgeRangeAnswer.Source? = when (tier) {
            AgeRangeSource.TIER_A -> AgeRangeAnswer.Source.SELF_DECLARED
            AgeRangeSource.TIER_B -> AgeRangeAnswer.Source.GUARDIAN
            AgeRangeSource.TIER_C, AgeRangeSource.TIER_D -> AgeRangeAnswer.Source.VERIFIED
            // UNSPECIFIED, null (not shared) or a tier newer than this SDK.
            else -> null
        }

        fun errorName(error: Exception?): String = when (error) {
            is AgeSignalsException -> ERROR_NAMES[error.errorCode] ?: "AgeSignalsErrorCode.${error.errorCode}"
            is ApiException -> "ApiException.${error.statusCode}"
            else -> AgeRangeAnswer.UNEXPECTED
        }
    }
}
