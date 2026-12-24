#!/bin/bash
# Memasang aplikasi di emulator yang sudah menyala, menjalankan uji, lalu mengambil gambarnya.
set -u
adb shell settings put global hide_error_dialogs 1
P=id.vibetool.akuntansi
adb install -r -g app/build/outputs/apk/debug/app-debug.apk || exit 1
adb install -r -g app/build/outputs/apk/androidTest/debug/app-debug-androidTest.apk || exit 1
adb shell am instrument -w -e server "${SERVER:-http://10.0.2.2:8000}" $P.test/androidx.test.runner.AndroidJUnitRunner | tee uji.log
mkdir -p gambar
adb pull /sdcard/Android/data/$P/files/Pictures/uji gambar/ || true
adb logcat -d -t 400 > gambar/logcat.txt
cp uji.log gambar/
grep -q "^OK (" uji.log
