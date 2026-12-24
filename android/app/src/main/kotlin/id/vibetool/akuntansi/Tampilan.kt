package id.vibetool.akuntansi

import android.app.Activity
import android.graphics.Typeface
import android.view.Gravity
import android.view.View
import android.view.ViewGroup.LayoutParams.MATCH_PARENT
import android.view.ViewGroup.LayoutParams.WRAP_CONTENT
import android.widget.Button
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView
import androidx.core.graphics.Insets
import androidx.core.view.ViewCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import android.content.res.Configuration

fun Activity.dp(n: Int): Int = (n * resources.displayMetrics.density).toInt()

/** Isi tidak boleh tertutup bilah status, tombol navigasi, atau papan ketik. */
fun Activity.jagaTepi(v: View) {
    val gelap = resources.configuration.uiMode and Configuration.UI_MODE_NIGHT_MASK == Configuration.UI_MODE_NIGHT_YES
    WindowCompat.setDecorFitsSystemWindows(window, false)
    WindowCompat.getInsetsController(window, v).apply {
        isAppearanceLightStatusBars = !gelap
        isAppearanceLightNavigationBars = !gelap
    }
    ViewCompat.setOnApplyWindowInsetsListener(v) { x, w ->
        val i: Insets = w.getInsets(WindowInsetsCompat.Type.systemBars() or WindowInsetsCompat.Type.displayCutout() or WindowInsetsCompat.Type.ime())
        x.setPadding(i.left, i.top, i.right, i.bottom)
        WindowInsetsCompat.CONSUMED
    }
}

class Lajur(private val a: Activity) {
    val kolom = LinearLayout(a).apply {
        orientation = LinearLayout.VERTICAL
        gravity = Gravity.CENTER_VERTICAL
        setPadding(a.dp(24), a.dp(32), a.dp(24), a.dp(24))
    }
    val akar = ScrollView(a).apply {
        isFillViewport = true
        setBackgroundColor(a.getColor(R.color.latar))
        addView(kolom, MATCH_PARENT, WRAP_CONTENT)
    }

    fun <T : View> pasang(v: T, atas: Int = 0, lebar: Int = MATCH_PARENT): T {
        kolom.addView(v, LinearLayout.LayoutParams(lebar, WRAP_CONTENT).apply { topMargin = a.dp(atas) })
        return v
    }

    fun teks(isi: CharSequence, ukuran: Float = 16f, tebal: Boolean = false, redup: Boolean = false, atas: Int = 8): TextView = pasang(TextView(a).apply {
        text = isi
        textSize = ukuran
        setTextColor(a.getColor(if (redup) R.color.tinta2 else R.color.tinta))
        if (tebal) typeface = Typeface.DEFAULT_BOLD
        setLineSpacing(0f, 1.2f)
    }, atas)

    fun tombol(isi: CharSequence, utama: Boolean = true, atas: Int = 16, tekan: (View) -> Unit): Button = pasang(Button(a).apply {
        text = isi
        isAllCaps = false
        textSize = 16f
        minHeight = a.dp(48)
        if (utama) {
            setTextColor(a.getColor(android.R.color.white))
            backgroundTintList = a.getColorStateList(R.color.merek)
        }
        setOnClickListener(tekan)
    }, atas)
}
