@props([
    'label'    => null,
    'name'     => null,
    'required' => false,
    'help'     => null,
    // dalam=true: label diletakkan di DALAM kolom (lihat ui-refresh.css bagian 25). Label besar seperti
    // placeholder saat kolom kosong, mengecil ke atas saat kolom diisi atau sedang diketik.
    'dalam'    => false,
])

@php
    $isi = (string) $slot;
    $pakaiDalam = false;
    if ($dalam && $label) {
        // Tidak semua isian cocok dengan label di dalam. Yang dikecualikan otomatis memakai tampilan biasa:
        // unggah berkas, centang/radio, dropdown yang bisa dicari (select2), isian dengan ikon atau awalan
        // yang ditempel (Rp, kaca pembesar), dan grup yang berisi lebih dari satu isian.
        // Input hidden tidak boleh dihitung sebagai "isian" dan tidak boleh disuntik placeholder/id:
        // placeholder pada hidden mengubah hasil :has(input:not(:placeholder-shown)) sehingga label
        // tidak pernah naik-turun mengikuti isi kolom yang terlihat.
        $bukanHidden = '(?![^>]*\\btype\\s*=\\s*["\']?hidden\\b)';
        // Isian bisa ditulis langsung (<input>) atau lewat komponen (<x-form.input>, <x-form.select>).
        // Keduanya dibedakan oleh awalan "x-form." pada nama tag; atribut yang disuntikkan
        // diteruskan komponen ke elemen aslinya lewat $attributes->merge().
        $tag = '((?:x-form\\.)?(?:input|select|textarea))';
        $jumlahIsian = preg_match_all('/<' . $tag . '\b' . $bukanHidden . '/i', $isi);
        // Elemen blok di slot (pembungkus dengan teks/icon/petunjuk, tombol, paragraf) menandakan
        // slot bukan satu kolom tunggal. Label absolut akan menimpa konten itu, jadi pakai label statis.
        $dikecualikan = preg_match('/type="(file|checkbox|radio|color|range)"|select2|\babsolute\b|x-data|contenteditable/i', $isi)
            || preg_match('/<(?:div|p|table|ul|ol|section|button|h[1-6]|hr|fieldset)\b/i', $isi);
        $pakaiDalam = $jumlahIsian === 1 && !$dikecualikan;
        if ($pakaiDalam) {
            // Label mengambang membutuhkan placeholder (boleh spasi) untuk mengenali kolom kosong.
            $isi = preg_replace_callback('/<(x-form\.input|input)\b' . $bukanHidden . '(?![^>]*\bplaceholder=)/i',
                fn($m) => '<' . $m[1] . ' placeholder=" "', $isi, 1);
            $isi = preg_replace('/<textarea\b(?![^>]*\bplaceholder=)/i', '<textarea placeholder=" "', $isi, 1);
            // Hubungkan label dengan isian yang terlihat (klik label = fokus ke isian, dibaca pembaca layar).
            if (preg_match('/<' . $tag . '\b' . $bukanHidden . '[^>]*\bid="([^"]+)"/i', $isi, $m)) {
                $idIsian = $m[2];
            } else {
                $idIsian = 'ld-' . substr(md5($label . ($name ?? '') . uniqid('', true)), 0, 10);
                $isi = preg_replace_callback('/<' . $tag . '\b' . $bukanHidden . '/i',
                    fn($m) => '<' . $m[1] . ' id="' . $idIsian . '"', $isi, 1);
            }
        }
    }
@endphp

<div {{ $attributes->merge(['class' => 'w-full']) }}>
    @if($pakaiDalam)
        <div class="ld">
            {!! $isi !!}
            <label class="ld-label" for="{{ $idIsian }}" title="{{ $label }}">{{ $label }}@if($required)<span class="ld-wajib" aria-hidden="true">*</span>@endif</label>
        </div>
    @else
        @if($label)
            <label class="block text-[10px] font-medium text-slate-500 uppercase tracking-widest mb-2 ml-2">
                {{ $label }}
                @if($required)
                    <span class="text-rose-500">*</span>
                @endif
            </label>
        @endif

        {{ $slot }}
    @endif

    @if($name)
        @error($name)
            <p class="mt-1.5 ml-2 text-xs font-medium text-rose-500">{{ $message }}</p>
        @enderror
    @endif

    @if($help)
        <p class="mt-1.5 ml-2 text-xs font-medium text-slate-500">{{ $help }}</p>
    @endif
</div>
