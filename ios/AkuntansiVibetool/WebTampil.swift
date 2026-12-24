import SwiftUI
import WebKit

struct Berkas: Identifiable {
    let url: URL
    var id: URL { url }
}

/// Keadaan halaman yang sedang tampil dan pekerjaan yang diminta halaman itu ke HP.
@MainActor
final class Halaman: NSObject, ObservableObject {
    @Published var putus = false
    @Published var memindai = false
    @Published var mintaAtur = false
    @Published var berkas: Berkas?
    fileprivate(set) weak var web: WKWebView?
    fileprivate var alamat = ""
    fileprivate var tujuan: [ObjectIdentifier: URL] = [:]

    func muatUlang() {
        putus = false
        if web?.url == nil, let u = URL(string: alamat + "/") { web?.load(URLRequest(url: u)) } else { web?.reload() }
    }

    func hasilPindai(_ kode: String?) {
        memindai = false
        let isi = kode.flatMap { try? String(data: JSONEncoder().encode($0), encoding: .utf8) } ?? "null"
        web?.evaluateJavaScript("window.hasilPindai(\(isi))")
    }

    static func lupakan() async {
        await WKWebsiteDataStore.default().removeData(ofTypes: WKWebsiteDataStore.allWebsiteDataTypes(), modifiedSince: .distantPast)
    }

    fileprivate func cetak() {
        guard let web else { return }
        let p = UIPrintInteractionController.shared
        let i = UIPrintInfo(dictionary: nil)
        i.jobName = web.title ?? "Akuntansi Vibetool"
        i.outputType = .general
        p.printInfo = i
        p.printFormatter = web.viewPrintFormatter()
        p.present(animated: true)
    }
}

struct WebTampil: UIViewRepresentable {
    let halaman: Halaman
    let alamat: String

    func makeUIView(context: Context) -> WKWebView {
        let k = WKWebViewConfiguration()
        k.applicationNameForUserAgent = "AkuntansiVibetool/\(Bundle.main.infoDictionary?["CFBundleShortVersionString"] ?? "")"
        k.userContentController.add(Pesan(halaman), name: "aplikasi")
        let w = WKWebView(frame: .zero, configuration: k)
        w.navigationDelegate = halaman
        w.uiDelegate = halaman
        w.allowsBackForwardNavigationGestures = true
        w.isOpaque = false
        w.backgroundColor = UIColor(named: "Latar")
        halaman.web = w
        halaman.alamat = alamat
        halaman.putus = false
        if let u = URL(string: alamat + "/") { w.load(URLRequest(url: u)) }
        return w
    }

    func updateUIView(_ w: WKWebView, context: Context) {}

    static func dismantleUIView(_ w: WKWebView, coordinator: ()) {
        w.configuration.userContentController.removeScriptMessageHandler(forName: "aplikasi")
    }
}

/// Pesan dari halaman. Hanya bingkai utama dari alamat server yang didengar.
private final class Pesan: NSObject, WKScriptMessageHandler {
    weak var halaman: Halaman?

    init(_ h: Halaman) { halaman = h }

    func userContentController(_ c: WKUserContentController, didReceive m: WKScriptMessage) {
        guard let h = halaman, m.frameInfo.isMainFrame, let u = m.frameInfo.request.url ?? m.webView?.url, Alamat.milikServer(u, h.alamat),
              let isi = m.body as? [String: Any] else { return }
        switch isi["jenis"] as? String {
        case "cetak": h.cetak()
        case "pindai": h.memindai = true
        case "atur": h.mintaAtur = true
        default: break
        }
    }
}

extension Halaman: WKNavigationDelegate, WKUIDelegate, WKDownloadDelegate {
    func webView(_ w: WKWebView, decidePolicyFor a: WKNavigationAction) async -> WKNavigationActionPolicy {
        guard let u = a.request.url else { return .cancel }
        if a.shouldPerformDownload { return Alamat.milikServer(u, alamat) ? .download : .cancel }
        if a.targetFrame?.isMainFrame == false || Alamat.milikServer(u, alamat) || u.scheme == "about" { return .allow }
        bukaLuar(u)
        return .cancel
    }

    func webView(_ w: WKWebView, decidePolicyFor r: WKNavigationResponse) async -> WKNavigationResponsePolicy {
        let lampiran = (r.response as? HTTPURLResponse)?.value(forHTTPHeaderField: "Content-Disposition")?.lowercased().hasPrefix("attachment") == true
        return lampiran || !r.canShowMIMEType ? .download : .allow
    }

    func webView(_ w: WKWebView, navigationAction: WKNavigationAction, didBecome d: WKDownload) { d.delegate = self }

    func webView(_ w: WKWebView, navigationResponse: WKNavigationResponse, didBecome d: WKDownload) { d.delegate = self }

    func download(_ d: WKDownload, decideDestinationUsing r: URLResponse, suggestedFilename nama: String) async -> URL? {
        let f = FileManager.default.temporaryDirectory.appendingPathComponent(UUID().uuidString, isDirectory: true)
        try? FileManager.default.createDirectory(at: f, withIntermediateDirectories: true)
        let u = f.appendingPathComponent((nama as NSString).lastPathComponent)
        tujuan[ObjectIdentifier(d)] = u
        return u
    }

    func downloadDidFinish(_ d: WKDownload) {
        if let u = tujuan.removeValue(forKey: ObjectIdentifier(d)) { berkas = Berkas(url: u) }
    }

    func download(_ d: WKDownload, didFailWithError e: Error, resumeData: Data?) { tujuan.removeValue(forKey: ObjectIdentifier(d)) }

    func webView(_ w: WKWebView, didFailProvisionalNavigation n: WKNavigation!, withError e: Error) {
        let x = e as NSError
        // 102: dialihkan menjadi unduhan. -999: dibatalkan karena pindah halaman.
        if x.code != 102 && x.code != NSURLErrorCancelled { putus = true }
    }

    func webView(_ w: WKWebView, didFinish n: WKNavigation!) { putus = false }

    func webViewWebContentProcessDidTerminate(_ w: WKWebView) { w.reload() }

    /// Tautan yang membuka jendela baru: halaman server tetap di sini, yang lain di Safari atau WhatsApp.
    func webView(_ w: WKWebView, createWebViewWith c: WKWebViewConfiguration, for a: WKNavigationAction, windowFeatures f: WKWindowFeatures) -> WKWebView? {
        if let u = a.request.url { if Alamat.milikServer(u, alamat) { w.load(a.request) } else { bukaLuar(u) } }
        return nil
    }

    func webView(_ w: WKWebView, runJavaScriptAlertPanelWithMessage m: String, initiatedByFrame f: WKFrameInfo) async { _ = await tanya(m, batal: false) }

    func webView(_ w: WKWebView, runJavaScriptConfirmPanelWithMessage m: String, initiatedByFrame f: WKFrameInfo) async -> Bool { await tanya(m, batal: true) }

    private func tanya(_ m: String, batal: Bool) async -> Bool {
        guard var atas = web?.window?.rootViewController else { return false }
        while let x = atas.presentedViewController { atas = x }
        return await withCheckedContinuation { k in
            let a = UIAlertController(title: nil, message: m, preferredStyle: .alert)
            if batal { a.addAction(UIAlertAction(title: String(localized: "Batal"), style: .cancel) { _ in k.resume(returning: false) }) }
            a.addAction(UIAlertAction(title: "OK", style: .default) { _ in k.resume(returning: true) })
            atas.present(a, animated: true)
        }
    }

    private func bukaLuar(_ u: URL) {
        guard ["https", "http", "mailto", "tel", "whatsapp"].contains(u.scheme?.lowercased() ?? "") else { return }
        UIApplication.shared.open(u)
    }
}

/// Lembar bagikan: simpan ke Files, kirim lewat WhatsApp, atau cetak.
struct BagikanView: UIViewControllerRepresentable {
    let berkas: URL

    func makeUIViewController(context: Context) -> UIActivityViewController { UIActivityViewController(activityItems: [berkas], applicationActivities: nil) }

    func updateUIViewController(_ v: UIActivityViewController, context: Context) {}
}
