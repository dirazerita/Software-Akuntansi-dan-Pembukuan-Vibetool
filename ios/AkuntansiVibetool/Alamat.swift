import Foundation

enum Alamat {
    enum Hasil { case cocok, tanpaHttps, tidakTersambung, bukan }

    /// "usahaanda.com/masuk" menjadi "https://usahaanda.com". Nil bila bukan alamat.
    static func rapikan(_ teks: String) -> String? {
        let t = teks.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !t.isEmpty, t.rangeOfCharacter(from: .whitespacesAndNewlines) == nil,
              let u = URLComponents(string: t.contains("://") ? t : "https://" + t),
              let host = u.host?.lowercased(), !host.isEmpty, u.user == nil,
              let skema = u.scheme?.lowercased(), ["http", "https"].contains(skema) else { return nil }
        return asal(skema, host, u.port)
    }

    private static func asal(_ skema: String, _ host: String, _ port: Int?) -> String {
        let p = port == nil || port == (skema == "https" ? 443 : 80) ? "" : ":\(port!)"
        return "\(skema)://\(host)\(p)"
    }

    static func milikServer(_ url: URL, _ alamat: String) -> Bool {
        guard let s = url.scheme?.lowercased(), let h = url.host?.lowercased() else { return false }
        return asal(s, h, url.port) == alamat
    }

    /// Tanpa https sandi bisa dibaca orang lain di jalan, jadi hanya boleh di jaringan sendiri.
    static func jaringanSendiri(_ alamat: String) -> Bool {
        guard let host = URLComponents(string: alamat)?.host else { return false }
        if host == "localhost" || host.hasSuffix(".local") || host.hasSuffix(".lan") { return true }
        let b = host.split(separator: ".", omittingEmptySubsequences: false).compactMap { UInt8($0) }
        guard b.count == 4, host.split(separator: ".").count == 4 else { return false }
        return b[0] == 10 || b[0] == 127 || (b[0] == 172 && (16...31).contains(b[1])) || (b[0] == 192 && b[1] == 168)
    }

    static func periksa(_ alamat: String) async -> Hasil {
        if alamat.hasPrefix("http://") && !jaringanSendiri(alamat) { return .tanpaHttps }
        guard let u = URL(string: alamat + "/aplikasi.json") else { return .bukan }
        do {
            let (d, r) = try await URLSession(configuration: .ephemeral).data(for: URLRequest(url: u, timeoutInterval: 15))
            guard (r as? HTTPURLResponse)?.statusCode == 200, r.url.map({ milikServer($0, alamat) }) == true,
                  let j = try? JSONSerialization.jsonObject(with: d) as? [String: Any], j["aplikasi"] as? String == "akuntansi-vibetool" else { return .bukan }
            return .cocok
        } catch {
            return .tidakTersambung
        }
    }
}
