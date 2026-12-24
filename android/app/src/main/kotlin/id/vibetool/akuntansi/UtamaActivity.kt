package id.vibetool.akuntansi

import android.Manifest
import android.annotation.SuppressLint
import android.app.DownloadManager
import android.app.KeyguardManager
import android.content.ActivityNotFoundException
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.net.http.SslError
import android.os.Build
import android.os.Bundle
import android.os.Environment
import android.os.Message
import android.os.SystemClock
import android.print.PrintAttributes
import android.print.PrintManager
import android.provider.MediaStore
import android.view.View
import android.view.ViewGroup.LayoutParams.MATCH_PARENT
import android.webkit.CookieManager
import android.webkit.SslErrorHandler
import android.webkit.URLUtil
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.FrameLayout
import android.widget.ProgressBar
import android.widget.Toast
import androidx.activity.ComponentActivity
import androidx.activity.addCallback
import androidx.activity.result.contract.ActivityResultContracts
import androidx.core.content.FileProvider
import androidx.core.content.IntentCompat
import androidx.core.net.toUri
import androidx.webkit.JavaScriptReplyProxy
import androidx.webkit.WebViewCompat
import androidx.webkit.WebViewFeature
import com.journeyapps.barcodescanner.ScanContract
import com.journeyapps.barcodescanner.ScanOptions
import java.io.File
import org.json.JSONObject

/** Halaman pembukuan dari server pengguna, ditambah kamera, berkas, cetak, unduhan, dan kunci layar. */
class UtamaActivity : ComponentActivity() {
    private lateinit var setelan: Setelan
    lateinit var web: WebView
        private set
    private lateinit var maju: ProgressBar
    private lateinit var tirai: FrameLayout

    /** Terpisah dari [tirai] dan selalu di atasnya, supaya halaman tidak tersambung tidak pernah menggantikan kunci. */
    lateinit var gembok: FrameLayout
        private set

    private var pilihBerkas: ValueCallback<Array<Uri>>? = null
    private var foto: Uri? = null
    private var berkasDiminta: Pair<Array<String>, Boolean>? = null
    private var balasan: JavaScriptReplyProxy? = null
    private var terkunci = false
    private var mintaKunci = false
    private var keluarPada = 0L

    /** Nota yang dibagikan aplikasi lain; dipakai sekali saat halaman meminta berkas. */
    private var nota: Uri? = null

    private val hasilBerkas = registerForActivityResult(ActivityResultContracts.StartActivityForResult()) { r ->
        val d = r.data
        val isi: Array<Uri>? = when {
            r.resultCode != RESULT_OK -> null
            d?.clipData != null -> d.clipData!!.let { c -> Array(c.itemCount) { c.getItemAt(it).uri } }
            d?.data != null -> arrayOf(d.data!!)
            else -> foto?.let { arrayOf(it) }
        }
        // Berkas milik aplikasi ini sendiri tidak boleh terkirim lewat pemilih berkas aplikasi lain.
        pilihBerkas?.onReceiveValue(isi?.filter { it.scheme == "content" && (it == foto || it.authority != "$packageName.berkas") }?.toTypedArray())
        pilihBerkas = null
    }
    private val izinKameraBerkas = registerForActivityResult(ActivityResultContracts.RequestPermission()) { ya ->
        berkasDiminta?.let { (jenis, banyak) -> bukaPemilih(jenis, banyak, ya) }
    }
    private val hasilPindai = registerForActivityResult(ScanContract()) { r ->
        balasan?.postMessage(JSONObject().put("jenis", "pindai").put("kode", r.contents ?: JSONObject.NULL).toString())
    }
    private val hasilAlamat = registerForActivityResult(ActivityResultContracts.StartActivityForResult()) {
        if (setelan.alamat == null) finish() else muatAwal()
    }
    private val hasilKunci = registerForActivityResult(ActivityResultContracts.StartActivityForResult()) { r ->
        mintaKunci = false
        if (r.resultCode == RESULT_OK) {
            terkunci = false
            gembok.visibility = View.GONE
        }
    }

    @SuppressLint("SetJavaScriptEnabled")
    override fun onCreate(simpanan: Bundle?) {
        super.onCreate(simpanan)
        setelan = Setelan(this)
        web = WebView(this).apply { id = R.id.web }
        maju = ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal).apply { visibility = View.GONE }
        tirai = FrameLayout(this).apply { visibility = View.GONE }
        gembok = FrameLayout(this).apply {
            visibility = View.GONE
            isClickable = true
        }
        val akar = FrameLayout(this).apply {
            setBackgroundColor(getColor(R.color.latar))
            addView(web, MATCH_PARENT, MATCH_PARENT)
            addView(maju, MATCH_PARENT, dp(3))
            addView(tirai, MATCH_PARENT, MATCH_PARENT)
            addView(gembok, MATCH_PARENT, MATCH_PARENT)
        }
        setContentView(akar)
        jagaTepi(akar)

        web.settings.apply {
            javaScriptEnabled = true
            domStorageEnabled = true
            allowFileAccess = false
            allowContentAccess = false
            mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
            setSupportMultipleWindows(true)
            userAgentString = "$userAgentString AkuntansiVibetool/${BuildConfig.VERSION_NAME}"
        }
        CookieManager.getInstance().setAcceptThirdPartyCookies(web, false)
        web.webViewClient = Klien()
        web.webChromeClient = Chrome()
        web.setDownloadListener { url, _, letak, tipe, _ -> unduh(url, letak, tipe) }

        onBackPressedDispatcher.addCallback(this) {
            if (terkunci) moveTaskToBack(true) else if (web.canGoBack()) web.goBack() else finish()
        }
        terimaNota(intent)
        if (setelan.alamat == null) hasilAlamat.launch(Intent(this, AlamatActivity::class.java))
        else if (simpanan == null || web.restoreState(simpanan) == null) muatAwal() else pasangJembatan()
        PekerjaKabar.atur(this)
        if (setelan.kunci) kunci()
    }

    private fun muatAwal() {
        val a = setelan.alamat ?: return
        pasangJembatan()
        val t = intent.getStringExtra(TAUTAN)?.takeIf { it.startsWith("/") && !it.startsWith("//") }
        web.loadUrl(a + (t ?: if (nota != null) "/dokumen/daftar/biaya" else "/"))
    }

    private var jembatanUntuk: String? = null

    /** Hanya halaman dari alamat server yang bisa memakai jembatan ini. */
    private fun pasangJembatan() {
        val asal = Alamat.asal(setelan.alamat ?: return)
        if (jembatanUntuk == asal || !WebViewFeature.isFeatureSupported(WebViewFeature.WEB_MESSAGE_LISTENER)) return
        if (jembatanUntuk != null) WebViewCompat.removeWebMessageListener(web, "aplikasi")
        WebViewCompat.addWebMessageListener(web, "aplikasi", setOf(asal)) { _, pesan, _, utama, jawab ->
            if (!utama) return@addWebMessageListener
            val x = runCatching { JSONObject(pesan.data ?: "") }.getOrNull() ?: return@addWebMessageListener
            when (x.optString("jenis")) {
                "cetak" -> cetak()
                "atur" -> hasilAlamat.launch(Intent(this, AlamatActivity::class.java))
                "pindai" -> {
                    balasan = jawab
                    hasilPindai.launch(ScanOptions().setPrompt(getString(R.string.arahkan)).setBeepEnabled(true).setOrientationLocked(false))
                }
            }
        }
        jembatanUntuk = asal
    }

    override fun onNewIntent(baru: Intent) {
        super.onNewIntent(baru)
        intent = baru
        terimaNota(baru)
        if (nota != null || baru.hasExtra(TAUTAN)) muatAwal()
    }

    private fun terimaNota(i: Intent) {
        if (i.action != Intent.ACTION_SEND) return
        nota = IntentCompat.getParcelableExtra(i, Intent.EXTRA_STREAM, Uri::class.java)?.takeIf { it.scheme == "content" }
        if (nota != null) Toast.makeText(this, R.string.nota_siap, Toast.LENGTH_LONG).show()
    }

    override fun onSaveInstanceState(s: Bundle) {
        super.onSaveInstanceState(s)
        web.saveState(s)
    }

    override fun onStart() {
        super.onStart()
        if (setelan.kunci && keluarPada != 0L && SystemClock.elapsedRealtime() - keluarPada > 60_000) kunci()
    }

    override fun onStop() {
        super.onStop()
        CookieManager.getInstance().flush()
        if (!mintaKunci) keluarPada = SystemClock.elapsedRealtime()
    }

    override fun onDestroy() {
        web.destroy()
        super.onDestroy()
    }

    private fun kunci() {
        terkunci = true
        gembok.removeAllViews()
        val l = Lajur(this)
        l.teks(getString(R.string.nama_aplikasi), 24f, tebal = true)
        l.tombol(getString(R.string.buka_kunci)) { mintaBuka() }
        gembok.addView(l.akar, MATCH_PARENT, MATCH_PARENT)
        gembok.visibility = View.VISIBLE
        mintaBuka()
    }

    private fun mintaBuka() {
        @Suppress("DEPRECATION")
        val i = getSystemService(KeyguardManager::class.java).createConfirmDeviceCredentialIntent(getString(R.string.nama_aplikasi), getString(R.string.buka_kunci))
        if (i == null) {
            // Kunci layar HP sudah dihapus pemiliknya, jadi tidak ada yang bisa diminta lagi.
            setelan.kunci = false
            terkunci = false
            gembok.visibility = View.GONE
        } else if (!mintaKunci) {
            mintaKunci = true
            hasilKunci.launch(i)
        }
    }

    fun putus() {
        tirai.removeAllViews()
        val l = Lajur(this)
        l.teks(getString(R.string.tidak_tersambung), 24f, tebal = true)
        l.teks(getString(R.string.ket_tidak_tersambung), redup = true)
        l.tombol(getString(R.string.coba_lagi)) {
            tirai.visibility = View.GONE
            web.reload()
        }
        l.tombol(getString(R.string.ganti_alamat), utama = false, atas = 8) {
            tirai.visibility = View.GONE
            hasilAlamat.launch(Intent(this, AlamatActivity::class.java))
        }
        tirai.addView(l.akar, MATCH_PARENT, MATCH_PARENT)
        tirai.visibility = View.VISIBLE
    }

    private fun cetak() {
        val judul = web.title?.ifBlank { null } ?: getString(R.string.nama_aplikasi)
        getSystemService(PrintManager::class.java).print(judul, web.createPrintDocumentAdapter(judul), PrintAttributes.Builder().setMediaSize(PrintAttributes.MediaSize.ISO_A4).build())
    }

    fun unduh(url: String, letak: String?, tipe: String?) {
        val a = setelan.alamat
        if (a == null || !Alamat.milikServer(url, a)) return bukaLuar(url.toUri())
        if (Build.VERSION.SDK_INT <= 28 && checkSelfPermission(Manifest.permission.WRITE_EXTERNAL_STORAGE) != PackageManager.PERMISSION_GRANTED) {
            requestPermissions(arrayOf(Manifest.permission.WRITE_EXTERNAL_STORAGE), 1)
            return
        }
        val nama = URLUtil.guessFileName(url, letak, tipe)
        runCatching {
            val q = DownloadManager.Request(url.toUri()).setTitle(nama).setMimeType(tipe)
                .addRequestHeader("Cookie", CookieManager.getInstance().getCookie(url).orEmpty())
                .addRequestHeader("User-Agent", web.settings.userAgentString)
                .setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED)
                .setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, nama)
            getSystemService(DownloadManager::class.java).enqueue(q)
        }.onSuccess { Toast.makeText(this, getString(R.string.mengunduh, nama), Toast.LENGTH_LONG).show() }
            .onFailure { Toast.makeText(this, R.string.gagal_unduh, Toast.LENGTH_LONG).show() }
    }

    private fun bukaLuar(u: Uri) {
        if (u.scheme !in listOf("https", "http", "mailto", "tel", "whatsapp")) return
        try {
            startActivity(Intent(Intent.ACTION_VIEW, u).addCategory(Intent.CATEGORY_BROWSABLE))
        } catch (_: ActivityNotFoundException) {
            Toast.makeText(this, R.string.tidak_ada_aplikasi, Toast.LENGTH_LONG).show()
        }
    }

    private fun bukaPemilih(jenis: Array<String>, banyak: Boolean, kamera: Boolean) {
        berkasDiminta = null
        val tipe = jenis.flatMap { it.split(",") }.map { it.trim() }.filter { it.isNotEmpty() }
            .map { if (it.startsWith(".")) android.webkit.MimeTypeMap.getSingleton().getMimeTypeFromExtension(it.drop(1)) ?: "*/*" else it }.distinct()
        val pilih = Intent(Intent.ACTION_GET_CONTENT).addCategory(Intent.CATEGORY_OPENABLE).putExtra(Intent.EXTRA_ALLOW_MULTIPLE, banyak)
        pilih.type = tipe.singleOrNull() ?: "*/*"
        if (tipe.size > 1 && "*/*" !in tipe) pilih.putExtra(Intent.EXTRA_MIME_TYPES, tipe.toTypedArray())
        val pilihan = Intent.createChooser(pilih, getString(R.string.pilih_berkas))
        foto = null
        if (kamera) {
            val f = File(cacheDir, "foto").apply { mkdirs() }.let { d ->
                d.listFiles()?.filter { it.lastModified() < System.currentTimeMillis() - 86_400_000 }?.forEach(File::delete)
                File(d, "nota-${System.currentTimeMillis()}.jpg")
            }
            foto = FileProvider.getUriForFile(this, "$packageName.berkas", f)
            pilihan.putExtra(Intent.EXTRA_INITIAL_INTENTS, arrayOf(Intent(MediaStore.ACTION_IMAGE_CAPTURE).putExtra(MediaStore.EXTRA_OUTPUT, foto).addFlags(Intent.FLAG_GRANT_WRITE_URI_PERMISSION)))
        }
        hasilBerkas.launch(pilihan)
    }

    private inner class Klien : WebViewClient() {
        override fun shouldOverrideUrlLoading(v: WebView, r: WebResourceRequest): Boolean {
            if (!r.isForMainFrame || Alamat.milikServer(r.url.toString(), setelan.alamat ?: return false)) return false
            bukaLuar(r.url)
            return true
        }

        override fun onReceivedError(v: WebView, r: WebResourceRequest, e: WebResourceError) {
            if (r.isForMainFrame) putus()
        }

        /** Sertifikat yang salah tidak pernah diterima. */
        override fun onReceivedSslError(v: WebView, h: SslErrorHandler, e: SslError) {
            h.cancel()
            putus()
        }
    }

    private inner class Chrome : WebChromeClient() {
        override fun onProgressChanged(v: WebView, n: Int) {
            maju.progress = n
            maju.visibility = if (n < 100) View.VISIBLE else View.GONE
        }

        override fun onShowFileChooser(v: WebView, jawab: ValueCallback<Array<Uri>>, p: FileChooserParams): Boolean {
            pilihBerkas?.onReceiveValue(null)
            pilihBerkas = null
            nota?.let {
                nota = null
                jawab.onReceiveValue(arrayOf(it))
                return true
            }
            pilihBerkas = jawab
            val banyak = p.mode == FileChooserParams.MODE_OPEN_MULTIPLE
            val gambar = p.acceptTypes.all { it.isBlank() } || p.acceptTypes.any { "image" in it || "jpg" in it || "png" in it }
            when {
                !gambar || !packageManager.hasSystemFeature(PackageManager.FEATURE_CAMERA_ANY) -> bukaPemilih(p.acceptTypes, banyak, false)
                checkSelfPermission(Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED -> bukaPemilih(p.acceptTypes, banyak, true)
                else -> {
                    berkasDiminta = p.acceptTypes to banyak
                    izinKameraBerkas.launch(Manifest.permission.CAMERA)
                }
            }
            return true
        }

        /** Tautan yang membuka jendela baru: halaman server tetap di sini, yang lain di peramban atau WhatsApp. */
        override fun onCreateWindow(v: WebView, dialog: Boolean, olehPengguna: Boolean, hasil: Message): Boolean {
            if (!olehPengguna) return false
            val sementara = WebView(this@UtamaActivity)
            sementara.webViewClient = object : WebViewClient() {
                override fun shouldOverrideUrlLoading(x: WebView, r: WebResourceRequest): Boolean {
                    val a = setelan.alamat
                    if (a != null && Alamat.milikServer(r.url.toString(), a)) web.loadUrl(r.url.toString()) else bukaLuar(r.url)
                    x.destroy()
                    return true
                }
            }
            (hasil.obj as WebView.WebViewTransport).webView = sementara
            hasil.sendToTarget()
            return true
        }
    }

    companion object {
        const val TAUTAN = "tautan"
    }
}
