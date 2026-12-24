import java.util.Properties

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

// Versi mengikuti aplikasi webnya supaya tidak ada dua nomor yang harus diingat.
val versi = Regex("'versi' => '([0-9.]+)'").find(file("../../config/app.php").readText())!!.groupValues[1]
val (besar, kecil, tambal) = versi.split(".").map(String::toInt)

// Kunci penandatangan milik pemilik aplikasi, dari variabel lingkungan atau android/kunci.properties. Tidak pernah disimpan di repo.
val kunci = Properties().apply { rootProject.file("kunci.properties").takeIf { it.exists() }?.inputStream()?.use(::load) }
fun rahasia(nama: String): String? = System.getenv(nama)?.takeIf { it.isNotBlank() } ?: kunci.getProperty(nama)

android {
    namespace = "id.vibetool.akuntansi"
    compileSdk = 36

    defaultConfig {
        applicationId = "id.vibetool.akuntansi"
        minSdk = 26
        targetSdk = 36
        versionCode = besar * 10000 + kecil * 100 + tambal
        versionName = versi
        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"
    }

    androidResources {
        localeFilters += listOf("in", "en")
    }

    signingConfigs {
        rahasia("KUNCI_BERKAS")?.let { berkas ->
            create("rilis") {
                storeFile = rootProject.file(berkas)
                storePassword = rahasia("KUNCI_SANDI")
                keyAlias = rahasia("KUNCI_ALIAS")
                keyPassword = rahasia("KUNCI_SANDI_ALIAS") ?: rahasia("KUNCI_SANDI")
            }
        }
    }

    buildTypes {
        release {
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"))
            signingConfig = signingConfigs.findByName("rilis")
        }
    }

    buildFeatures {
        buildConfig = true
    }
    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
}

kotlin {
    jvmToolchain(17)
}

dependencies {
    implementation("androidx.core:core-ktx:1.16.0")
    implementation("androidx.activity:activity-ktx:1.10.1")
    implementation("androidx.webkit:webkit:1.14.0")
    implementation("androidx.work:work-runtime-ktx:2.10.5")
    implementation("com.journeyapps:zxing-android-embedded:4.3.0")
    androidTestImplementation("androidx.test.ext:junit:1.2.1")
    androidTestImplementation("androidx.test:runner:1.6.2")
    androidTestImplementation("androidx.test:rules:1.6.1")
    androidTestImplementation("androidx.test.uiautomator:uiautomator:2.3.0")
}
