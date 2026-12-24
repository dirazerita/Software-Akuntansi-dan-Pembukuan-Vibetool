import SwiftUI

@main
struct AkuntansiVibetoolApp: App {
    @StateObject private var setelan = Setelan()

    var body: some Scene {
        WindowGroup {
            UtamaView().environmentObject(setelan).tint(Color("AccentColor"))
        }
    }
}
