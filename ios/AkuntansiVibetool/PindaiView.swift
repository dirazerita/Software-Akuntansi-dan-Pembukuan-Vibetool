import AVFoundation
import SwiftUI

/// Kamera pembaca barcode dan QR untuk kasir.
struct PindaiView: View {
    let selesai: (String?) -> Void
    @State private var boleh: Bool?

    var body: some View {
        ZStack(alignment: .bottom) {
            Color.black.ignoresSafeArea()
            if boleh == true { KameraView(selesai: selesai).ignoresSafeArea() }
            VStack(spacing: 14) {
                Text(boleh == false ? "Izinkan kamera untuk aplikasi ini di Pengaturan HP." : "Arahkan ke barcode atau QR").foregroundStyle(.white)
                Button("Selesai") { selesai(nil) }.buttonStyle(.borderedProminent)
            }.padding(32)
        }
        .task { boleh = AVCaptureDevice.default(for: .video) == nil ? false : await AVCaptureDevice.requestAccess(for: .video) }
    }
}

private struct KameraView: UIViewControllerRepresentable {
    let selesai: (String?) -> Void

    func makeUIViewController(context: Context) -> KameraController { KameraController(selesai) }

    func updateUIViewController(_ v: KameraController, context: Context) {}
}

final class KameraController: UIViewController, AVCaptureMetadataOutputObjectsDelegate {
    private let sesi = AVCaptureSession()
    private let selesai: (String?) -> Void
    private var lapis: AVCaptureVideoPreviewLayer?
    private var sudah = false

    init(_ s: @escaping (String?) -> Void) {
        selesai = s
        super.init(nibName: nil, bundle: nil)
    }

    required init?(coder: NSCoder) { fatalError("tidak dipakai") }

    override func viewDidLoad() {
        super.viewDidLoad()
        guard let k = AVCaptureDevice.default(for: .video), let i = try? AVCaptureDeviceInput(device: k), sesi.canAddInput(i) else { return }
        sesi.addInput(i)
        let o = AVCaptureMetadataOutput()
        guard sesi.canAddOutput(o) else { return }
        sesi.addOutput(o)
        o.setMetadataObjectsDelegate(self, queue: .main)
        o.metadataObjectTypes = [.ean13, .ean8, .upce, .code128, .code39, .code93, .itf14, .qr].filter(o.availableMetadataObjectTypes.contains)
        let l = AVCaptureVideoPreviewLayer(session: sesi)
        l.videoGravity = .resizeAspectFill
        view.layer.addSublayer(l)
        lapis = l
        let s = sesi
        DispatchQueue.global(qos: .userInitiated).async { s.startRunning() }
    }

    override func viewDidLayoutSubviews() {
        super.viewDidLayoutSubviews()
        lapis?.frame = view.bounds
    }

    override func viewWillDisappear(_ a: Bool) {
        super.viewWillDisappear(a)
        let s = sesi
        DispatchQueue.global(qos: .userInitiated).async { s.stopRunning() }
    }

    func metadataOutput(_ o: AVCaptureMetadataOutput, didOutput x: [AVMetadataObject], from c: AVCaptureConnection) {
        guard !sudah, let k = (x.first as? AVMetadataMachineReadableCodeObject)?.stringValue else { return }
        sudah = true
        UINotificationFeedbackGenerator().notificationOccurred(.success)
        selesai(k)
    }
}
