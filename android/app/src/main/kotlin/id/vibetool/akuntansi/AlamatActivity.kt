package id.vibetool.akuntansi

import android.Manifest
import android.app.KeyguardManager
import android.os.Build
import android.os.Bundle
import android.text.InputType
import android.view.View
import android.view.inputmethod.EditorInfo
import android.webkit.CookieManager
import android.widget.CheckBox
import android.widget.EditText
import android.widget.ImageView
import android.widget.Toast
import androidx.activity.ComponentActivity
import androidx.activity.result.contract.ActivityResultContracts
import kotlin.concurrent.thread

/** Alamat server, kunci layar, dan kabar. Dibuka sekali di awal, atau dari halaman Akun saya. */
class AlamatActivity : ComponentActivity() {
    private lateinit var setelan: Setelan
    private val izinKabar = registerForActivityResult(ActivityResultContracts.RequestPermission()) { selesai() }

    override fun onCreate(simpanan: Bundle?) {
        super.onCreate(simpanan)
        setelan = Setelan(this)
        val l = Lajur(this)
        l.pasang(ImageView(this).apply {
            setImageResource(R.mipmap.ikon)
            contentDescription = null
        }, lebar = dp(64))
        l.teks(getString(R.string.judul_alamat), 24f, tebal = true, atas = 20)
        l.teks(getString(R.string.ket_alamat), redup = true)
        val isian = l.pasang(EditText(this).apply {
            id = R.id.alamat
            hint = getString(R.string.contoh_alamat)
            contentDescription = getString(R.string.judul_alamat)
            inputType = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_URI
            imeOptions = EditorInfo.IME_ACTION_GO
            isSingleLine = true
            minHeight = dp(52)
            setText(setelan.alamat.orEmpty())
        }, 20)
        val galat = l.teks("", 14f).apply {
            setTextColor(getColor(android.R.color.holo_red_light))
            visibility = View.GONE
            accessibilityLiveRegion = View.ACCESSIBILITY_LIVE_REGION_POLITE
        }
        val kunci = l.pasang(CheckBox(this).apply {
            text = getString(R.string.kunci_hp)
            textSize = 16f
            minHeight = dp(48)
            isChecked = setelan.kunci
            setOnCheckedChangeListener { x, ya ->
                if (ya && !getSystemService(KeyguardManager::class.java).isDeviceSecure) {
                    x.isChecked = false
                    Toast.makeText(this@AlamatActivity, R.string.kunci_tidak_ada, Toast.LENGTH_LONG).show()
                }
            }
        }, 12)
        val kabar = l.pasang(CheckBox(this).apply {
            text = getString(R.string.kabar)
            textSize = 16f
            minHeight = dp(48)
            isChecked = setelan.kabar
        })
        l.teks(getString(R.string.ket_kabar), 14f, redup = true, atas = 0)
        val tombol = l.tombol(getString(R.string.buka), atas = 24) {}
        tombol.id = R.id.buka
        l.teks(getString(R.string.merek), 13f, redup = true, atas = 32)

        fun kirim() {
            val alamat = Alamat.rapikan(isian.text.toString())
            galat.visibility = View.GONE
            if (alamat == null) return tampilkan(galat, R.string.galat_alamat)
            tombol.isEnabled = false
            tombol.setText(R.string.memeriksa)
            thread {
                val h = Alamat.periksa(alamat)
                runOnUiThread {
                    if (isDestroyed) return@runOnUiThread
                    tombol.isEnabled = true
                    tombol.setText(R.string.buka)
                    when (h) {
                        Alamat.Hasil.COCOK -> {
                            if (setelan.alamat != alamat) {
                                // Kuki server lama tidak dibawa ke server baru.
                                if (setelan.alamat != null) CookieManager.getInstance().removeAllCookies(null)
                                setelan.alamat = alamat
                            }
                            setelan.kunci = kunci.isChecked
                            setelan.kabar = kabar.isChecked
                            PekerjaKabar.atur(this)
                            if (kabar.isChecked && Build.VERSION.SDK_INT >= 33) izinKabar.launch(Manifest.permission.POST_NOTIFICATIONS) else selesai()
                        }
                        Alamat.Hasil.TANPA_HTTPS -> tampilkan(galat, R.string.galat_http)
                        Alamat.Hasil.TIDAK_TERSAMBUNG -> tampilkan(galat, R.string.galat_sambung)
                        Alamat.Hasil.BUKAN -> tampilkan(galat, R.string.galat_bukan)
                        Alamat.Hasil.SALAH -> tampilkan(galat, R.string.galat_alamat)
                    }
                }
            }
        }
        tombol.setOnClickListener { kirim() }
        isian.setOnEditorActionListener { _, _, _ -> kirim(); true }
        setContentView(l.akar)
        jagaTepi(l.akar)
    }

    private fun tampilkan(v: android.widget.TextView, teks: Int) {
        v.setText(teks)
        v.visibility = View.VISIBLE
    }

    private fun selesai() {
        setResult(RESULT_OK)
        finish()
    }

    /** Setelan kunci tidak boleh tertinggal terbuka saat HP berpindah tangan. */
    override fun onStop() {
        super.onStop()
        if (setelan.kunci && setelan.alamat != null && !isChangingConfigurations && !isFinishing) finish()
    }
}
