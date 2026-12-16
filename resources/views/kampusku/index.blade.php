<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Kampusku · Akses ruangan</title>
    @vite('resources/js/app.js')
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f6f2ef;color:#302528;font:16px/1.45 "Segoe UI",sans-serif}
        main{width:min(460px,100%);margin:30px auto;background:#fff;border:1px solid #e3d9d6;border-radius:23px;overflow:hidden}
        header{background:#842c42;color:white;padding:22px 26px;display:flex;justify-content:space-between;align-items:center;gap:10px}
        header strong{font-size:23px;letter-spacing:-.04em}header span{font-size:13px}section{padding:24px}
        h1,h2,p{margin:0 0 10px}h1{font-size:30px;letter-spacing:-.04em}h2{font-size:19px}p,small{color:#65565b}
        article,details{padding:16px;border:1px solid #e6dddc;border-radius:13px;margin:14px 0}.visit{background:#edf5ee;border-color:#cee2cf}
        .success,.error{padding:12px;border-radius:10px;background:#e3f3e7}.error{background:#ffebe7;color:#7d2936}
        button,.file{font-family:inherit;font-size:14px;font-weight:600;display:inline-block;cursor:pointer;border:0;border-radius:9px;padding:12px 15px;background:#842c42;color:white}
        .file{background:#f0e4e6;color:#702c40;position:relative}.file input{position:absolute;inset:0;width:100%;opacity:0;cursor:pointer}
        .controls{display:flex;gap:8px;flex-wrap:wrap}.status{margin:12px 0;color:#5e5055;font-size:14px}details summary{cursor:pointer}
        input[type=text]{display:block;font:inherit;width:100%;border:1px solid #bbaeb1;border-radius:7px;padding:8px;margin:12px 0}
        #reader{overflow:hidden;border-radius:9px;margin-bottom:10px}#reader video{max-width:100%}[hidden]{display:none!important}
        @media(max-width:500px){main{margin:0;min-height:100dvh;border-radius:0;border:0}}
    </style>
</head>
<body><main>
    <header><strong>Kampusku</strong><span>{{ auth()->user()->name }}</span></header>
    <section><h1>Akses ruangan</h1>
        @if(session('success'))<p class="success" role="status">{{ session('success') }}</p>@endif
        @if(session('error') || $errors->any())<p class="error" role="alert">{{ session('error') ?: $errors->first() }}</p>@endif
        @forelse($visits as $visit)
            <article class="visit"><small>Kunjungan aktif</small><h2>{{ $visit->room->code }} · {{ $visit->room->name }}</h2>
                <p>Check-in {{ $visit->checked_in_at->format('d/m/Y H.i') }}</p>
                <form method="post" action="{{ route('scan.kampusku.out', $visit) }}">@csrf<button>Checkout dari ruangan</button></form>
            </article>
        @empty
            <p>Belum ada kunjungan aktif.</p>
        @endforelse
        <article><h2>Pindai QR ruangan</h2><p>Gunakan QR cetakan Campus Space saat jadwal check-in peminjaman Anda dibuka.</p>
            <div id="reader" data-qr-scanner></div>
            <div class="controls"><button type="button" data-qr-start hidden>Aktifkan kamera</button>
                <label class="file" data-qr-file-label hidden>Pilih foto QR<input type="file" accept="image/*" data-qr-file></label></div>
            <div class="status" data-qr-scanner-status role="status"></div>
        </article>
        <details><summary>Masukkan tautan dari QR</summary>
            <form method="post" action="{{ route('scan.kampusku.in') }}" data-kampusku-checkin>@csrf
                <input id="code" name="code" type="text" aria-label="Tautan QR Campus Space" placeholder="…/scan/…" maxlength="512" required>
                <button>Periksa akses dan check-in</button>
            </form>
        </details>
    </section>
</main></body></html>
