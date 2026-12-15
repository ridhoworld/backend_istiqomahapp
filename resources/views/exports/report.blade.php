<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #16241D; }
    h1 { font-size: 18px; color: #0D8A5A; margin: 0 0 2px 0; }
    .meta { color: #5C6B63; margin-bottom: 12px; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #0D8A5A; color: #fff; padding: 5px; text-align: left; }
    td { padding: 4px 5px; border-bottom: 1px solid #E2EAE5; }
    tr:nth-child(even) td { background: #F7FAF8; }
    .ok { color: #0D8A5A; font-weight: bold; }
    .no { color: #D64545; }
    .c { text-align: center; }
    .matrix th, .matrix td { padding: 3px 2px; font-size: 8px; text-align: center; }
    .matrix td.t, .matrix th.t { text-align: left; }
</style>
</head>
<body>
    <h1>Istiqomah - Laporan Konsistensi</h1>
    <div class="meta">
        {{ $user->name }} &bull; {{ $from }} s/d {{ $to }} &bull; Dibuat {{ $generatedAt }}
    </div>

    @if ($type === 'matrix')
        <table class="matrix">
            <thead>
                <tr>
                    <th class="t">Task</th>
                    @foreach ($dates as $d)
                        <th>{{ \Carbon\Carbon::parse($d)->format('d/m') }}</th>
                    @endforeach
                    <th>Selesai</th>
                    <th>%</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td class="t">{{ $row['title'] }}</td>
                        @foreach ($row['cells'] as $cell)
                            <td class="{{ $cell === 'Y' ? 'ok' : 'no' }}">{{ $cell === 'Y' ? 'V' : ($cell === 'N' ? '-' : '') }}</td>
                        @endforeach
                        <td>{{ $row['done'] }}</td>
                        <td>{{ $row['percent'] }}%</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <table>
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Nama Task</th>
                    <th>Status</th>
                    <th>Waktu Centang</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td>{{ $row['date'] }}</td>
                        <td>{{ $row['title'] }}</td>
                        <td class="{{ $row['done'] ? 'ok' : 'no' }}">{{ $row['done'] ? 'Selesai' : 'Tidak' }}</td>
                        <td>{{ $row['time'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if (count($rows) === 0)
        <p class="meta">Tidak ada data pada rentang ini.</p>
    @endif
</body>
</html>

