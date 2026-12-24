package id.vibetool.akuntansi

import android.Manifest
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import android.webkit.CookieManager
import androidx.core.app.NotificationCompat
import androidx.work.Constraints
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.NetworkType
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.Worker
import androidx.work.WorkerParameters
import java.net.HttpURLConnection
import java.net.URL
import java.util.concurrent.TimeUnit
import org.json.JSONObject

/** Mengambil kabar yang belum dibaca memakai kuki masuk yang sama dengan halamannya. */
class PekerjaKabar(c: Context, p: WorkerParameters) : Worker(c, p) {
    override fun doWork(): Result {
        periksa(applicationContext)
        return Result.success()
    }

    companion object {
        private const val SALURAN = "kabar"

        fun atur(c: Context) {
            val w = WorkManager.getInstance(c)
            if (!Setelan(c).kabar) {
                w.cancelUniqueWork("kabar")
                return
            }
            w.enqueueUniquePeriodicWork(
                "kabar", ExistingPeriodicWorkPolicy.UPDATE,
                PeriodicWorkRequestBuilder<PekerjaKabar>(15, TimeUnit.MINUTES).setConstraints(Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build()).build(),
            )
        }

        /** Mengembalikan jumlah kabar yang ditampilkan, atau -1 bila server tidak menjawab atau belum masuk. */
        fun periksa(c: Context): Int {
            val s = Setelan(c)
            val alamat = s.alamat ?: return -1
            val kuki = CookieManager.getInstance().getCookie(alamat) ?: return -1
            val dulu = s.kabarTerakhir
            val j = try {
                val k = URL("$alamat/pemberitahuan/baru?sesudah=${dulu ?: 0}").openConnection() as HttpURLConnection
                try {
                    k.connectTimeout = 15_000
                    k.readTimeout = 15_000
                    k.instanceFollowRedirects = false
                    k.setRequestProperty("Cookie", kuki)
                    k.setRequestProperty("Accept", "application/json")
                    if (k.responseCode != 200) return -1
                    JSONObject(k.inputStream.bufferedReader().use { it.readText() })
                } finally {
                    k.disconnect()
                }
            } catch (_: Exception) {
                return -1
            }
            // Pemeriksaan pertama hanya mencatat posisinya, supaya kabar lama tidak bermunculan sekaligus.
            val data = j.optJSONArray("data")
            var n = 0
            if (dulu != null && data != null) {
                for (i in data.length() - 1 downTo 0) {
                    val x = data.getJSONObject(i)
                    tampilkan(c, x.getLong("id"), x.optString("judul"), x.optString("isi"), x.optString("tautan"))
                    n++
                }
            }
            s.kabarTerakhir = maxOf(dulu ?: 0, j.optLong("terakhir"))
            return n
        }

        private fun tampilkan(c: Context, id: Long, judul: String, isi: String, tautan: String) {
            if (Build.VERSION.SDK_INT >= 33 && c.checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) return
            val m = c.getSystemService(NotificationManager::class.java)
            m.createNotificationChannel(NotificationChannel(SALURAN, c.getString(R.string.saluran_kabar), NotificationManager.IMPORTANCE_DEFAULT))
            val buka = Intent(c, UtamaActivity::class.java).putExtra(UtamaActivity.TAUTAN, tautan).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
            m.notify(
                id.toInt(),
                NotificationCompat.Builder(c, SALURAN).setSmallIcon(R.drawable.ikon_kabar).setColor(c.getColor(R.color.merek)).setContentTitle(judul).setContentText(isi)
                    .setStyle(NotificationCompat.BigTextStyle().bigText(isi)).setAutoCancel(true)
                    // Rincian tidak tampil di layar terkunci.
                    .setVisibility(NotificationCompat.VISIBILITY_PRIVATE)
                    .setContentIntent(PendingIntent.getActivity(c, id.toInt(), buka, PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT)).build(),
            )
        }
    }
}
