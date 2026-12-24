package id.vibetool.akuntansi

import android.app.DownloadManager
import android.content.Context
import android.content.Intent
import android.graphics.Bitmap
import android.os.Environment
import android.os.SystemClock
import android.webkit.CookieManager
import androidx.test.core.app.ActivityScenario
import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.platform.app.InstrumentationRegistry
import androidx.test.rule.GrantPermissionRule
import androidx.test.uiautomator.By
import androidx.test.uiautomator.UiDevice
import androidx.test.uiautomator.Until
import java.io.File
import java.util.concurrent.CountDownLatch
import java.util.concurrent.TimeUnit
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith

/** Dijalankan di emulator, dengan server aplikasi berisi perusahaan contoh di komputer yang sama. */
@RunWith(AndroidJUnit4::class)
class AplikasiTest {
    @get:Rule
    val izin: GrantPermissionRule = GrantPermissionRule.grant(android.Manifest.permission.POST_NOTIFICATIONS, android.Manifest.permission.CAMERA)

    private val alat = InstrumentationRegistry.getInstrumentation()
    private val c: Context = alat.targetContext
    private val hp = UiDevice.getInstance(alat)
    private val server = InstrumentationRegistry.getArguments().getString("server") ?: "http://10.0.2.2:8000"

    @Before
    fun bersihkan() {
        // Emulator yang baru menyala kadang menutup layar dengan "Pixel Launcher isn't responding", yang bukan milik aplikasi ini.
        hp.executeShellCommand("settings put global hide_error_dialogs 1")
        hp.wakeUp()
        singkirkanDialogLain()
        Setelan(c).apply {
            alamat = null
            kunci = false
            kabar = false
        }
        val l = CountDownLatch(1)
        alat.runOnMainSync { CookieManager.getInstance().removeAllCookies { l.countDown() } }
        l.await(10, TimeUnit.SECONDS)
    }

    @Test
    fun alamatDirapikanDanDibatasi() {
        assertEquals("https://usahaanda.com", Alamat.rapikan(" usahaanda.com/masuk "))
        assertEquals("http://192.168.1.10:8000", Alamat.rapikan("http://192.168.1.10:8000/"))
        assertNull(Alamat.rapikan("bukan alamat"))
        assertNull(Alamat.rapikan("file:///data/x"))
        assertNull(Alamat.rapikan("https://a@b.com"))
        assertEquals(Alamat.Hasil.TANPA_HTTPS, Alamat.periksa("http://usahaanda.com"))
        assertTrue(Alamat.jaringanSendiri("http://172.16.0.2"))
        assertFalse(Alamat.jaringanSendiri("http://172.32.0.2"))
        assertTrue(Alamat.milikServer("https://A.com/x?y", "https://a.com"))
        assertFalse(Alamat.milikServer("https://a.com.jahat.net/", "https://a.com"))
        assertFalse(Alamat.milikServer("http://a.com/", "https://a.com"))
        assertFalse(Alamat.milikServer("javascript:alert(1)", "https://a.com"))
    }

    @Test
    fun alurDariAlamatSampaiUnduhLaporan() {
        val s = ActivityScenario.launch<UtamaActivity>(Intent(c, UtamaActivity::class.java))
        val isian = sampai(90_000) {
            singkirkanDialogLain()
            hp.findObject(By.clazz("android.widget.EditText"))
        }
        gambar("1-alamat")
        if (isian == null) throw AssertionError("Isian alamat tidak tampil. Di layar: ${hp.currentPackageName}, " + hp.findObjects(By.textContains("")).mapNotNull { it.text }.take(12))
        isian.text = server
        hp.findObject(By.text(c.getString(R.string.buka))).click()

        tunggu(s, "location.pathname === '/masuk' && document.querySelector('[name=password]') !== null")
        gambar("2-masuk")
        jalankan(s, "document.querySelector('[name=email]').value='contoh@contoh.test'; document.querySelector('[name=password]').value='rahasia-123'; document.querySelector('[name=password]').form.requestSubmit(); true")
        tunggu(s, "location.pathname === '/' && document.querySelector('nav') !== null")
        gambar("3-beranda")
        assertEquals("true", jalankan(s, "document.documentElement.scrollWidth <= innerWidth"))

        // Tombol kamera di kasir hanya ada di aplikasi HP.
        buka(s, "/kasir")
        tunggu(s, "[...document.querySelectorAll('main button')].some(b => b.textContent.includes('Kamera'))")
        gambar("4-kasir")

        // Laporan Excel masuk ke folder Download, memakai kuki masuk yang sama.
        s.onActivity { it.unduh("$server/laporan/neraca?unduh=xlsx", null, "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet") }
        val m = c.getSystemService(DownloadManager::class.java)
        val hasil = sampai(60_000) {
            m.query(DownloadManager.Query()).use { k ->
                if (!k.moveToFirst()) null
                else when (k.getInt(k.getColumnIndexOrThrow(DownloadManager.COLUMN_STATUS))) {
                    DownloadManager.STATUS_SUCCESSFUL -> k.getLong(k.getColumnIndexOrThrow(DownloadManager.COLUMN_TOTAL_SIZE_BYTES))
                    DownloadManager.STATUS_FAILED -> -k.getLong(k.getColumnIndexOrThrow(DownloadManager.COLUMN_REASON))
                    else -> null
                }
            }
        }
        assertTrue("ukuran unduhan $hasil", (hasil ?: 0) > 3000)

        // Kabar: pemeriksaan pertama hanya mencatat posisi, yang kedua dari nol menampilkan yang belum dibaca.
        Setelan(c).kabarTerakhir = null
        assertEquals(0, PekerjaKabar.periksa(c))
        Setelan(c).kabarTerakhir = 0
        assertTrue(PekerjaKabar.periksa(c) >= 0)

        // Dibuka lagi: tetap masuk tanpa menulis alamat.
        s.close()
        val lagi = ActivityScenario.launch<UtamaActivity>(Intent(c, UtamaActivity::class.java))
        tunggu(lagi, "location.pathname === '/' && document.querySelector('nav') !== null")

        // Alamat luar tidak pernah dimuat di dalam aplikasi.
        jalankan(lagi, "location.href = 'intent://x#Intent;scheme=http;end'; true")
        SystemClock.sleep(1500)
        assertEquals("\"/\"", jalankan(lagi, "location.pathname"))
        lagi.close()
    }

    /** Server mati saat dibuka tidak boleh menggantikan layar kunci. */
    @Test
    fun kunciTetapMenutupSaatTidakTersambung() {
        hp.executeShellCommand("locksettings set-pin 2468")
        try {
            Setelan(c).apply {
                alamat = "http://10.0.2.2:9"
                kunci = true
            }
            val s = ActivityScenario.launch<UtamaActivity>(Intent(c, UtamaActivity::class.java))
            SystemClock.sleep(3000)
            s.onActivity {
                it.putus()
                assertEquals(android.view.View.VISIBLE, it.gembok.visibility)
                val akar = it.gembok.parent as android.view.ViewGroup
                assertEquals(it.gembok, akar.getChildAt(akar.childCount - 1))
            }
            s.close()
        } finally {
            hp.pressBack()
            hp.executeShellCommand("locksettings clear --old 2468")
        }
    }

    /** Hanya menutup dialog milik aplikasi lain; bila aplikasi ini sendiri yang macet, ujinya harus gagal. */
    private fun singkirkanDialogLain() {
        val d = hp.findObject(By.textContains("isn't responding")) ?: return
        if (!d.text.orEmpty().contains(c.getString(R.string.nama_aplikasi))) hp.findObject(By.text("Close app"))?.click()
    }

    private fun buka(s: ActivityScenario<UtamaActivity>, jalur: String) = s.onActivity { it.web.loadUrl(server + jalur) }

    private fun jalankan(s: ActivityScenario<UtamaActivity>, js: String): String? {
        val l = CountDownLatch(1)
        var h: String? = null
        s.onActivity { it.web.evaluateJavascript(js) { x -> h = x; l.countDown() } }
        l.await(10, TimeUnit.SECONDS)
        return h
    }

    private fun tunggu(s: ActivityScenario<UtamaActivity>, syarat: String) {
        val ok = sampai(45_000) { if (jalankan(s, syarat) == "true") true else null }
        if (ok != true) {
            gambar("gagal")
            throw AssertionError("Tidak tercapai: $syarat, di " + jalankan(s, "location.href + ' ' + document.body.innerText.slice(0, 400)"))
        }
        SystemClock.sleep(800)
    }

    private fun <T> sampai(batas: Long, f: () -> T?): T? {
        val akhir = SystemClock.elapsedRealtime() + batas
        while (SystemClock.elapsedRealtime() < akhir) {
            f()?.let { return it }
            SystemClock.sleep(400)
        }
        return null
    }

    private fun gambar(nama: String) {
        val d = File(c.getExternalFilesDir(Environment.DIRECTORY_PICTURES), "uji").apply { mkdirs() }
        alat.uiAutomation.takeScreenshot()?.let { b -> File(d, "$nama.png").outputStream().use { b.compress(Bitmap.CompressFormat.PNG, 100, it) } }
    }
}
