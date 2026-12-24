{{-- Pilihan bahasa tampilan; nama bahasanya sengaja tidak diterjemahkan. --}}
<form method="post" action="/bahasa" {{ $attributes->merge(['class' => 'tanpa-cetak flex items-center gap-1 text-sm']) }}>@csrf
    @foreach (\App\Support\Bahasa::PILIHAN as $k => $l)<button name="bahasa" value="{{ $k }}" lang="{{ $k }}" class="rounded px-2 py-1 {{ \App\Support\Bahasa::kini() === $k ? 'font-semibold underline underline-offset-4' : 'hover:underline' }}" @if (\App\Support\Bahasa::kini() === $k) aria-current="true" @endif>{{ $l }}</button>@endforeach
</form>
