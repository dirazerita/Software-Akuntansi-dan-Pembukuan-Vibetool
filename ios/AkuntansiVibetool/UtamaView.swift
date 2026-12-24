import LocalAuthentication
import SwiftUI

struct UtamaView: View {
    @EnvironmentObject private var setelan: Setelan
    @Environment(\.scenePhase) private var fase
    @StateObject private var halaman = Halaman()
    @State private var atur = false
    @State private var terkunci = false
    @State private var mintaKunci = false
    @State private var keluarPada: Date?

    var body: some View {
        ZStack {
            Color("Latar").ignoresSafeArea()
            if let a = setelan.alamat {
                WebTampil(halaman: halaman, alamat: a).id(a).ignoresSafeArea(.container, edges: .bottom)
                if halaman.putus { putus }
                if terkunci { kunci }
            } else {
                AlamatView()
            }
        }
        .sheet(isPresented: $atur) { AlamatView(tutup: { atur = false }) }
        .fullScreenCover(isPresented: $halaman.memindai) { PindaiView { halaman.hasilPindai($0) } }
        .sheet(item: $halaman.berkas) { BagikanView(berkas: $0.url) }
        .onChange(of: halaman.mintaAtur) { _, ya in if ya { atur = true; halaman.mintaAtur = false } }
        .onAppear { if setelan.kunci && setelan.alamat != nil { terkunci = true; buka() } }
        .onChange(of: fase) { _, f in
            if f == .background { keluarPada = Date() }
            if f == .active, setelan.kunci, let k = keluarPada, Date().timeIntervalSince(k) > 60, !mintaKunci { atur = false; terkunci = true; buka() }
            if f == .active { keluarPada = nil }
        }
    }

    private var putus: some View {
        Lembar {
            Text("Tidak tersambung").font(.title2.bold())
            Text("Data pembukuan diambil langsung dari server. Periksa internet, lalu coba lagi.").foregroundStyle(.secondary)
            Button("Coba lagi") { halaman.muatUlang() }.buttonStyle(.borderedProminent)
            Button("Atur alamat dan kunci") { atur = true }
        }
    }

    private var kunci: some View {
        Lembar {
            Text(verbatim: "Akuntansi Vibetool").font(.title2.bold())
            Button("Buka pembukuan") { buka() }.buttonStyle(.borderedProminent)
        }
    }

    private func buka() {
        let k = LAContext()
        guard k.canEvaluatePolicy(.deviceOwnerAuthentication, error: nil) else {
            // Kode sandi HP sudah dihapus pemiliknya, jadi tidak ada yang bisa diminta lagi.
            setelan.kunci = false
            terkunci = false
            return
        }
        mintaKunci = true
        k.evaluatePolicy(.deviceOwnerAuthentication, localizedReason: String(localized: "Buka pembukuan")) { ya, _ in
            Task { @MainActor in
                mintaKunci = false
                if ya { terkunci = false }
            }
        }
    }
}

struct Lembar<Isi: View>: View {
    @ViewBuilder var isi: Isi

    var body: some View {
        VStack(alignment: .leading, spacing: 14) { isi }
            .padding(24)
            .frame(maxWidth: .infinity, maxHeight: .infinity, alignment: .leading)
            .background(Color("Latar"))
    }
}

struct AlamatView: View {
    @EnvironmentObject private var setelan: Setelan
    var tutup: (() -> Void)?
    @State private var teks = ""
    @State private var galat: LocalizedStringKey?
    @State private var memeriksa = false
    @State private var kunci = false

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 14) {
                Text("Alamat aplikasi Anda").font(.title.bold())
                Text("Aplikasi HP ini membuka pembukuan dari versi web yang sudah Anda pasang di hosting atau komputer kantor. Tulis alamatnya sekali saja.").foregroundStyle(.secondary)
                TextField(String("pembukuan.usahaanda.com"), text: $teks)
                    .textFieldStyle(.roundedBorder).textInputAutocapitalization(.never).autocorrectionDisabled().keyboardType(.URL).submitLabel(.go)
                    .accessibilityIdentifier("alamat").onSubmit(kirim)
                if let galat { Text(galat).font(.footnote).foregroundStyle(.red) }
                Toggle("Minta Face ID, Touch ID, atau kode HP setiap dibuka", isOn: $kunci)
                Button(action: kirim) { Text(memeriksa ? "Memeriksa…" : "Buka").frame(maxWidth: .infinity, minHeight: 34) }
                    .buttonStyle(.borderedProminent).disabled(memeriksa).accessibilityIdentifier("buka")
                if let tutup { Button("Batal", action: tutup) }
                Text(verbatim: "Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id").font(.footnote).foregroundStyle(.secondary).padding(.top, 24)
            }
            .padding(24)
        }
        .background(Color("Latar"))
        .onAppear { teks = setelan.alamat ?? ""; kunci = setelan.kunci }
    }

    private func kirim() {
        guard let a = Alamat.rapikan(teks) else { galat = "Alamatnya belum benar. Contoh: pembukuan.usahaanda.com"; return }
        if kunci && !LAContext().canEvaluatePolicy(.deviceOwnerAuthentication, error: nil) {
            kunci = false
            galat = "HP ini belum punya kode sandi. Pasang dulu di Pengaturan HP."
            return
        }
        galat = nil
        memeriksa = true
        Task {
            let h = await Alamat.periksa(a)
            memeriksa = false
            switch h {
            case .cocok:
                // Kuki server lama tidak dibawa ke server baru.
                if let lama = setelan.alamat, lama != a { await Halaman.lupakan() }
                setelan.kunci = kunci
                setelan.alamat = a
                tutup?()
            case .tanpaHttps: galat = "Alamat tanpa https hanya boleh untuk server di jaringan sendiri, misalnya http://192.168.1.10. Pasang https di hosting Anda dulu."
            case .tidakTersambung: galat = "Alamat itu tidak bisa dibuka. Periksa internet dan alamatnya."
            case .bukan: galat = "Alamat itu terbuka, tetapi bukan Akuntansi Vibetool versi 1.1 ke atas."
            }
        }
    }
}
