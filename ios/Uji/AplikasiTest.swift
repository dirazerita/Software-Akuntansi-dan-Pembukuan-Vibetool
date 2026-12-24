import XCTest

/// Dijalankan di simulator, dengan server aplikasi berisi perusahaan contoh di komputer yang sama.
final class AplikasiTest: XCTestCase {
    private let server = "http://localhost:8000"

    override func setUp() { continueAfterFailure = false }

    func testDariAlamatSampaiBeranda() {
        let a = XCUIApplication()
        a.launchArguments = ["-uji-bersih", "-AppleLanguages", "(id)", "-AppleLocale", "id_ID"]
        a.launch()

        let isian = a.textFields["alamat"]
        XCTAssertTrue(isian.waitForExistence(timeout: 30))
        gambar("1-alamat")

        // Alamat biasa tanpa https ditolak.
        isian.tap()
        isian.typeText("http://usahaanda.com")
        a.buttons["buka"].tap()
        XCTAssertTrue(a.staticTexts.matching(NSPredicate(format: "label CONTAINS 'tanpa https'")).firstMatch.waitForExistence(timeout: 10))

        isian.tap()
        isian.typeText(String(repeating: XCUIKeyboardKey.delete.rawValue, count: 40) + server + "\n")

        let web = a.webViews.firstMatch
        let email = web.textFields.firstMatch
        XCTAssertTrue(email.waitForExistence(timeout: 60))
        gambar("2-masuk")
        email.tap()
        email.typeText("contoh@contoh.test")
        let sandi = web.secureTextFields.firstMatch
        sandi.tap()
        sandi.typeText("rahasia-123\n")
        XCTAssertTrue(web.staticTexts.matching(NSPredicate(format: "label BEGINSWITH 'Halo'")).firstMatch.waitForExistence(timeout: 60))
        sleep(2)
        gambar("3-beranda")

        // Dibuka lagi: tetap di aplikasi, tanpa menulis alamat.
        a.terminate()
        a.launchArguments = ["-AppleLanguages", "(id)", "-AppleLocale", "id_ID"]
        a.launch()
        XCTAssertTrue(a.webViews.firstMatch.waitForExistence(timeout: 30))
        XCTAssertFalse(a.textFields["alamat"].exists)
    }

    private func gambar(_ nama: String) {
        let g = XCTAttachment(screenshot: XCUIScreen.main.screenshot())
        g.name = nama
        g.lifetime = .keepAlways
        add(g)
    }
}
