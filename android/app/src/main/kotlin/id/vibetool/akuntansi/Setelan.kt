package id.vibetool.akuntansi

import android.content.Context
import androidx.core.content.edit

/** Pilihan pengguna di HP ini. Data pembukuan tidak pernah disimpan di sini. */
class Setelan(c: Context) {
    private val p = c.applicationContext.getSharedPreferences("setelan", Context.MODE_PRIVATE)

    /** Asal server, misalnya https://pembukuan.usahaanda.com, tanpa garis miring di akhir. */
    var alamat: String?
        get() = p.getString("alamat", null)
        set(v) = p.edit {
            putString("alamat", v)
            remove("kabar_terakhir")
        }

    var kunci: Boolean
        get() = p.getBoolean("kunci", false)
        set(v) = p.edit { putBoolean("kunci", v) }

    var kabar: Boolean
        get() = p.getBoolean("kabar", false)
        set(v) = p.edit { putBoolean("kabar", v) }

    /** Nomor kabar terakhir yang sudah ditampilkan; null sebelum pemeriksaan pertama. */
    var kabarTerakhir: Long?
        get() = if (p.contains("kabar_terakhir")) p.getLong("kabar_terakhir", 0) else null
        set(v) = p.edit { if (v == null) remove("kabar_terakhir") else putLong("kabar_terakhir", v) }
}
