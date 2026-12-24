@props(['jenis', 'id', 'data', 'boleh' => true])
<section class="lembar mt-4 tanpa-cetak">
    <h2 class="lembar-kepala">Lampiran</h2>
    <div class="p-4">
        @foreach ($data as $l)
            <div class="flex items-center gap-2 border-b border-garis2 py-1.5 last:border-0">
                <x-ikon n="paperclip" class="h-4 w-4 flex-none text-tinta3" />
                <a class="tautan min-w-0 flex-1 truncate" href="/lampiran/{{ $l->id }}" target="_blank" rel="noopener">{{ $l->nama }}</a>
                <span class="text-sm text-tinta3">{{ number_format($l->ukuran / 1024, 0, ',', '.') }} KB</span>
                @if ($boleh)<form method="post" action="/lampiran/{{ $l->id }}" data-tanya="Hapus lampiran ini?">@csrf @method('delete')<button class="tbl tbl-kecil tbl-ikon tbl-bahaya" aria-label="Hapus {{ $l->nama }}"><x-ikon n="trash-2" /></button></form>@endif
            </div>
        @endforeach
        @if ($boleh)
            <form method="post" action="/lampiran/{{ $jenis }}/{{ $id }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2 {{ $data->isNotEmpty() ? 'mt-3' : '' }}">
                @csrf
                <input type="file" name="berkas[]" multiple required class="isian max-w-sm" aria-label="Pilih berkas lampiran">
                <button class="tbl"><x-ikon n="upload" />Unggah</button>
            </form>
        @elseif ($data->isEmpty())<p class="text-tinta2">Belum ada lampiran.</p>@endif
    </div>
</section>
