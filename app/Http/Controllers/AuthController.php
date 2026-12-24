<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Bahasa;
use App\Support\Penerima;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as Sandi;
use Illuminate\Validation\ValidationException;

class AuthController extends Dasar
{
    private function batasi(string $kunci, int $maks = 6): void
    {
        if (RateLimiter::tooManyAttempts($kunci, $maks)) {
            throw ValidationException::withMessages(['email' => 'Terlalu banyak percobaan. Coba lagi '.ceil(RateLimiter::availableIn($kunci) / 60).' menit lagi.']);
        }
        RateLimiter::hit($kunci, 300);
    }

    public static function bolehDaftar(): bool
    {
        return config('app.izinkan_daftar') || ! User::exists();
    }

    public function formMasuk()
    {
        return User::exists() ? view('auth.masuk') : redirect('/daftar');
    }

    public function masuk(Request $r)
    {
        $r->validate(['email' => 'required|email', 'password' => 'required|string']);
        $kunci = 'masuk:'.Str::lower($r->email).'|'.$r->ip();
        $this->batasi($kunci);
        $u = User::where('email', Str::lower($r->email))->first();
        if (! Hash::check($r->password, $u?->password ?? '$2y$12$QiLp./gV.pML/Mb4p.6EX.8TRFTEz8x3.LemvXnUPMsQ5OZf6l0Aq') || ! $u?->aktif) {
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.']);
        }
        RateLimiter::clear($kunci);
        if ($u->pakai_2fa) {
            $r->session()->put('tunggu_2fa', ['id' => $u->id, 'ingat' => $r->boolean('ingat'), 'sampai' => now()->addMinutes(10)->timestamp]);

            return redirect('/masuk/kode');
        }

        return $this->masukkan($r, $u, $r->boolean('ingat'));
    }

    private function masukkan(Request $r, User $u, bool $ingat)
    {
        Auth::login($u, $ingat);
        $r->session()->regenerate();

        return redirect()->intended('/');
    }

    public function formKode(Request $r)
    {
        return ($r->session()->get('tunggu_2fa.sampai') ?? 0) > time() ? view('auth.kode') : redirect('/masuk');
    }

    public function periksaKode(Request $r)
    {
        $t = $r->session()->get('tunggu_2fa');
        if (! $t || $t['sampai'] < time()) {
            return redirect('/masuk');
        }
        $kunci = "kode:{$t['id']}";
        $this->batasi($kunci, 8);
        $u = User::findOrFail($t['id']);
        if (! Totp::cocok($u->rahasia_2fa, (string) $r->kode)) {
            throw ValidationException::withMessages(['kode' => 'Kodenya tidak cocok. Pastikan jam ponsel tepat.']);
        }
        RateLimiter::clear($kunci);
        $r->session()->forget('tunggu_2fa');

        return $this->masukkan($r, $u, $t['ingat']);
    }

    public function formDaftar()
    {
        return self::bolehDaftar() ? view('auth.daftar', ['pertama' => ! User::exists()]) : redirect('/masuk')->with('galat', 'Pendaftaran mandiri ditutup. Minta pemilik perusahaan menambahkan akun Anda.');
    }

    public function daftar(Request $r)
    {
        abort_unless(self::bolehDaftar(), 403);
        $this->batasi('daftar:'.$r->ip(), 10);
        $r->merge(['email' => Str::lower(trim((string) $r->email))]);
        $d = $r->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:190|unique:users,email', 'password' => ['required', 'confirmed', Sandi::min(8)]], ['email.unique' => 'Email ini sudah terdaftar. Silakan masuk.', 'password.confirmed' => 'Kedua kata sandi tidak sama.']);
        $pertama = ! User::exists();
        $u = User::create($d);
        $u->forceFill(['admin_sistem' => $pertama])->save();

        return $this->masukkan($r, $u, false);
    }

    public function keluar(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect('/masuk');
    }

    public function formLupa()
    {
        return view('auth.lupa', ['siap' => Penerima::surelSiap()]);
    }

    public function lupa(Request $r)
    {
        $r->validate(['email' => 'required|email']);
        $this->batasi('lupa:'.$r->ip(), 5);
        if (Penerima::surelSiap()) {
            Password::sendResetLink(['email' => Str::lower($r->email)]);
        }

        return back()->with('pesan', 'Bila email itu terdaftar, tautan untuk mengganti kata sandi sudah dikirim.');
    }

    public function formAtur(Request $r, string $token)
    {
        return view('auth.atur', ['token' => $token, 'email' => $r->query('email')]);
    }

    public function atur(Request $r)
    {
        $r->validate(['token' => 'required', 'email' => 'required|email', 'password' => ['required', 'confirmed', Sandi::min(8)]]);
        $this->batasi('atur:'.$r->ip(), 8);
        $h = Password::reset($r->only('email', 'password', 'password_confirmation', 'token'), function (User $u, string $p) {
            $u->forceFill(['password' => $p, 'remember_token' => Str::random(60)])->save();
        });
        if ($h !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'Tautan ini tidak berlaku lagi. Minta tautan baru.']);
        }

        return redirect('/masuk')->with('pesan', 'Kata sandi sudah diganti. Silakan masuk.');
    }

    /** Ganti bahasa tampilan; berlaku juga sebelum masuk. */
    public function bahasa(Request $r)
    {
        $r->validate(['bahasa' => 'required|in:'.implode(',', array_keys(Bahasa::PILIHAN))]);
        $r->user()?->update(['bahasa' => $r->bahasa]);

        return back()->withCookie(cookie()->forever('bahasa', $r->bahasa));
    }

    public function akunSaya(Request $r)
    {
        $u = $r->user();
        $rahasia = null;
        if (! $u->pakai_2fa) {
            $rahasia = $r->session()->get('rahasia_2fa') ?? tap(Totp::rahasia(), fn ($x) => $r->session()->put('rahasia_2fa', $x));
        }

        return view('auth.akun-saya', ['u' => $u, 'rahasia' => $rahasia, 'qr' => $rahasia ? Totp::qr(Totp::alamat($rahasia, $u->email)) : null]);
    }

    public function simpanSaya(Request $r)
    {
        $u = $r->user();
        $r->validate(['name' => 'required|string|max:120', 'sandi_lama' => 'nullable|required_with:password|string', 'password' => ['nullable', 'confirmed', Sandi::min(8)]]);
        $u->name = $r->name;
        if ($r->password) {
            if (! Hash::check($r->sandi_lama, $u->password)) {
                throw ValidationException::withMessages(['sandi_lama' => 'Kata sandi lama salah.']);
            }
            $u->password = $r->password;
            Auth::logoutOtherDevices($r->sandi_lama);
        }
        $u->save();

        return back()->with('pesan', 'Akun Anda disimpan.');
    }

    public function duaLangkah(Request $r)
    {
        $u = $r->user();
        $this->batasi("2fa:{$u->id}", 10);
        if ($u->pakai_2fa) {
            if (! Hash::check((string) $r->sandi, $u->password)) {
                throw ValidationException::withMessages(['sandi' => 'Kata sandi salah.']);
            }
            $u->forceFill(['pakai_2fa' => false, 'rahasia_2fa' => null])->save();

            return back()->with('pesan', 'Verifikasi dua langkah dimatikan.');
        }
        $rahasia = $r->session()->get('rahasia_2fa');
        if (! $rahasia || ! Totp::cocok($rahasia, (string) $r->kode)) {
            throw ValidationException::withMessages(['kode' => 'Kodenya tidak cocok. Coba kode berikutnya.']);
        }
        $u->forceFill(['pakai_2fa' => true, 'rahasia_2fa' => $rahasia])->save();
        $r->session()->forget('rahasia_2fa');

        return back()->with('pesan', 'Verifikasi dua langkah aktif.');
    }
}
