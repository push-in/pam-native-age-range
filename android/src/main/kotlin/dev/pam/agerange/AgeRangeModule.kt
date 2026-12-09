package dev.pam.agerange

import android.app.Activity
import android.content.Context
import android.os.Handler
import android.os.Looper
import com.google.android.play.agesignals.AgeSignalsManagerFactory
import dev.pam.nativeapp.modules.ModuleCompletion
import dev.pam.nativeapp.modules.ModuleResultStatus
import dev.pam.nativeapp.modules.NativeModule

/**
 * The `age-range` module behind AgeRange::request() on Android: Google Play
 * Age Signals. PAM Native creates it with the app's activity, which Play
 * needs to show its age sharing prompt. Nothing runs until PHP asks, and the
 * answer goes only to the caller.
 */
class AgeRangeModule(context: Context) : NativeModule {
    private val activity = context as? Activity
    private val main = Handler(Looper.getMainLooper())
    private val flow by lazy {
        AgeSignalsFlow(AgeSignalsManagerFactory.create(context.applicationContext)) { task -> main.post(task) }
    }

    override fun invoke(method: String, payload: ByteArray, completion: ModuleCompletion) {
        if (method != "request") {
            completion.complete(ModuleResultStatus.FAILURE, "Unknown age-range method $method".toByteArray())
            return
        }
        // Google Play decides the age bands; the iOS age gates in the payload do not apply here.
        main.post {
            val screen = activity?.takeUnless { it.isFinishing || it.isDestroyed }
            if (screen == null) {
                completion.complete(ModuleResultStatus.SUCCESS, AgeRangeAnswer.unavailable(AgeRangeAnswer.NO_SCREEN).encode())
            } else {
                flow.request(screen) { answer -> completion.complete(ModuleResultStatus.SUCCESS, answer.encode()) }
            }
        }
    }
}
