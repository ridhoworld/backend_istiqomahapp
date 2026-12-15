<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Istiqomah — Pelacak Kebiasaan & Ibadah Harian</title>
    <style>
        :root {
            --primary: #0D8A5A;
            --primary-dark: #07633F;
            --primary-light: #E6F5EE;
            --sand: #D8B78E;
            --bg: #F7FAF8;
            --text: #16241D;
            --muted: #5C6B63;
            --border: #E2EAE5;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.6;
        }
        .container { max-width: 980px; margin: 0 auto; padding: 32px 20px 64px; }
        header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 48px; }
        .brand { display: flex; align-items: center; gap: 12px; font-weight: 800; font-size: 20px; }
        .brand img { width: 42px; height: 42px; border-radius: 10px; object-fit: cover; }
        .badge {
            background: var(--primary-light);
            color: var(--primary-dark);
            padding: 6px 12px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }
        .hero {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: #fff;
            border-radius: 24px;
            padding: 44px 32px;
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 28px;
            align-items: center;
        }
        .hero h1 { margin: 0 0 12px; font-size: 34px; line-height: 1.2; }
        .hero p { margin: 0 0 24px; color: rgba(255,255,255,0.88); max-width: 560px; }
        .hero img { width: 132px; height: 132px; border-radius: 28px; background: #fff; padding: 6px; object-fit: cover; }
        .btn {
            display: inline-flex; align-items: center; gap: 8px;
            background: var(--sand); color: var(--text);
            text-decoration: none; font-weight: 700;
            padding: 12px 22px; border-radius: 12px;
            transition: transform 0.15s ease;
        }
        .btn:hover { transform: translateY(-1px); }
        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
            margin-top: 32px;
        }
        .card {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 20px;
        }
        .card h3 { margin: 0 0 6px; font-size: 16px; color: var(--primary-dark); }
        .card p { margin: 0; font-size: 14px; color: var(--muted); }
        footer { text-align: center; margin-top: 48px; color: var(--muted); font-size: 13px; }
        @media (max-width: 680px) {
            .hero { grid-template-columns: 1fr; text-align: center; }
            .hero img { margin: 0 auto; }
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <div class="brand">
                <img src="{{ asset('images/logo.jpeg') }}" alt="Logo Istiqomah">
                <span>Istiqomah</span>
            </div>
            <span class="badge">v1.1 &bull; Android Ready</span>
        </header>

        <section class="hero">
            <div>
                <h1>Jaga Kebiasaan Harian dengan Konsisten.</h1>
                <p>
                    Catat ibadah, olahraga, belajar, dan target harianmu. Checklist otomatis reset setiap hari,
                    riwayat tersimpan rapi, lengkap dengan rekap streak, export PDF, dan Asisten AI.
                </p>
                <a class="btn" href="{{ url('/download/apk') }}">
                    Unduh Aplikasi Android (APK)
                </a>
            </div>
            <img src="{{ asset('images/logo.jpeg') }}" alt="Istiqomah App">
        </section>

        <section class="grid">
            <div class="card">
                <h3>Checklist Harian</h3>
                <p>Reset otomatis setiap pergantian hari sesuai zona waktu Anda, dengan batas koreksi 7 hari ke belakang.</p>
            </div>
            <div class="card">
                <h3>Riwayat Kalender</h3>
                <p>Telusuri catatan penyelesaian tugas di tanggal mana saja sejak akun dibuat.</p>
            </div>
            <div class="card">
                <h3>Rekap &amp; Streak</h3>
                <p>Pantau persentase konsistensi, streak saat ini, heatmap harian, dan unduh laporan PDF.</p>
            </div>
            <div class="card">
                <h3>Asisten AI &amp; Riwayat Chat</h3>
                <p>Konsultasikan evaluasi konsistensi dan dapatkan saran kebiasaan yang dipersonalisasi.</p>
            </div>
        </section>

        <footer>
            &copy; {{ date('Y') }} Istiqomah App &bull; API Status: <strong>Online</strong>
        </footer>
    </div>
</body>
</html>
