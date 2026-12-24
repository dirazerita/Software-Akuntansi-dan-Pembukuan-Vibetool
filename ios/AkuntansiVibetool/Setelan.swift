import Foundation

/// Pilihan pengguna di HP ini. Data pembukuan tidak pernah disimpan di sini.
@MainActor
final class Setelan: ObservableObject {
    @Published var alamat: String? { didSet { UserDefaults.standard.set(alamat, forKey: "alamat") } }
    @Published var kunci: Bool { didSet { UserDefaults.standard.set(kunci, forKey: "kunci") } }

    init() {
        if ProcessInfo.processInfo.arguments.contains("-uji-bersih") {
            UserDefaults.standard.removeObject(forKey: "alamat")
            UserDefaults.standard.removeObject(forKey: "kunci")
        }
        alamat = UserDefaults.standard.string(forKey: "alamat")
        kunci = UserDefaults.standard.bool(forKey: "kunci")
    }
}
