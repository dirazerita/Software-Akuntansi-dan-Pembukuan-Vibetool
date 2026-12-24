@include('errors.tampil', ['kode' => 403, 'judul' => 'Halaman ini tidak bisa Anda buka', 'teks' => $exception->getMessage() ?: 'Peran Anda tidak punya izin untuk halaman ini.'])
