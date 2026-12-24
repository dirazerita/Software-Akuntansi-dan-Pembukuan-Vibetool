package id.vibetool.akuntansi

import java.net.HttpURLConnection
import java.net.URI
import java.net.URL
import org.json.JSONObject

object Alamat {
    enum class Hasil { COCOK, SALAH, TANPA_HTTPS, TIDAK_TERSAMBUNG, BUKAN }

    /** "usahaanda.com/masuk" menjadi "https://usahaanda.com". Null bila bukan alamat. */
    fun rapikan(teks: String): String? {
        val t = teks.trim()
        if (t.isEmpty() || t.any { it.isWhitespace() }) return null
        val u = runCatching { URI(if ("://" in t) t else "https://$t") }.getOrNull() ?: return null
        val skema = u.scheme?.lowercase()
        val host = u.host?.lowercase()
        if (skema !in listOf("http", "https") || host.isNullOrEmpty() || u.userInfo != null) return null
        val port = if (u.port == -1 || u.port == (if (skema == "https") 443 else 80)) "" else ":${u.port}"
        return "$skema://$host$port"
    }

    /** Bagian yang dibandingkan saat berpindah halaman: skema, host, dan port. */
    fun asal(alamat: String): String {
        val u = URI(alamat)
        return "${u.scheme.lowercase()}://${u.host.lowercase()}" + (if (u.port == -1 || u.port == (if (u.scheme == "https") 443 else 80)) "" else ":${u.port}")
    }

    fun milikServer(url: String, alamat: String): Boolean = runCatching { asal(url) == asal(alamat) }.getOrDefault(false)

    /** Tanpa https sandi bisa dibaca orang lain di jalan, jadi hanya boleh di jaringan sendiri. */
    fun jaringanSendiri(alamat: String): Boolean {
        val host = URI(alamat).host ?: return false
        if (host == "localhost" || host.endsWith(".local") || host.endsWith(".lan")) return true
        val b = host.split(".").map { it.toIntOrNull() ?: return false }
        if (b.size != 4 || b.any { it !in 0..255 }) return false
        return b[0] == 10 || b[0] == 127 || (b[0] == 172 && b[1] in 16..31) || (b[0] == 192 && b[1] == 168)
    }

    /** Panggil di luar utas tampilan. */
    fun periksa(alamat: String): Hasil {
        if (alamat.startsWith("http://") && !jaringanSendiri(alamat)) return Hasil.TANPA_HTTPS
        val k = runCatching { URL("$alamat/aplikasi.json").openConnection() as HttpURLConnection }.getOrNull() ?: return Hasil.SALAH
        return try {
            k.connectTimeout = 10_000
            k.readTimeout = 10_000
            k.instanceFollowRedirects = false
            if (k.responseCode != 200) return Hasil.BUKAN
            val isi = k.inputStream.bufferedReader().use { r -> CharArray(2000).let { b -> String(b, 0, r.read(b).coerceAtLeast(0)) } }
            if (runCatching { JSONObject(isi).optString("aplikasi") }.getOrNull() == "akuntansi-vibetool") Hasil.COCOK else Hasil.BUKAN
        } catch (_: java.io.IOException) {
            Hasil.TIDAK_TERSAMBUNG
        } finally {
            k.disconnect()
        }
    }
}
