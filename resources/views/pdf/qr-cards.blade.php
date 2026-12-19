<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $targetLabel }}</title>
    <style>
        /* Ukuran kartu mengikuti standar CR80 (KTP/ID card): 85,6 x 53,98 mm. */
        @page {
            margin: 5mm 8mm;
        }
        html,
        body {
            margin: 0;
            padding: 0;
        }
        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8px;
            color: #1f2a1c;
        }
        .empty {
            font-size: 9px;
            color: #5e665b;
        }
        .card-page {
            width: 100%;
        }
        table.card-grid {
            width: 100%;
            border-collapse: collapse;
        }
        tr.card-row {
            page-break-inside: avoid;
        }
        td.card-cell {
            width: 50%;
            padding: 0 0 1.6mm 0;
            text-align: center;
            vertical-align: top;
            font-size: 0;
            line-height: 0;
        }
        /* Lebar/tinggi konten + border 0,3 mm = 85,6 x 53,98 mm. */
        .card {
            position: relative;
            display: inline-block;
            width: 85mm;
            height: 53.38mm;
            margin: 0;
            overflow: hidden;
            border: 0.3mm solid #3f5538;
            border-radius: 2.6mm;
            background: #ffffff;
            text-align: left;
            vertical-align: top;
        }
        table.card-banner {
            width: 100%;
            border-collapse: collapse;
            background: #dbead4;
            border-bottom: 0.25mm solid #b9cdb0;
        }
        table.card-banner td {
            height: 6.9mm;
            padding: 0 3mm;
            font-size: 8.36px;
            font-weight: bold;
            line-height: 1.2;
            color: #24391f;
            vertical-align: middle;
        }
        .banner-school {
            text-align: left;
        }
        .banner-badge {
            text-align: right;
            white-space: nowrap;
        }
        table.card-body {
            width: 100%;
            height: 40.9mm;
            border-collapse: collapse;
        }
        table.card-body td {
            vertical-align: middle;
        }
        .qr-col {
            width: 36%;
            padding: 0 0 0 3mm;
        }
        .qr-col img {
            display: block;
            width: 29mm;
            height: 29mm;
        }
        .info-col {
            padding: 0 3mm 0 2.8mm;
        }
        .name {
            margin-bottom: 1.2mm;
            font-size: 13px;
            font-weight: bold;
            line-height: 1.18;
            color: #14200f;
        }
        .meta {
            font-size: 9.4px;
            line-height: 1.45;
            color: #2b3627;
        }
        .token {
            position: absolute;
            left: 0;
            right: 0;
            bottom: 0;
            height: 4.8mm;
            padding: 0 3mm;
            overflow: hidden;
            border-top: 0.25mm solid #c9d4c4;
            background: #f1f4ef;
            font-family: "DejaVu Sans Mono", monospace;
            font-size: 7.92px;
            line-height: 4.8mm;
            color: #3a4536;
            white-space: nowrap;
        }
    </style>
</head>
<body>
    @forelse (array_chunk($cards, 10) as $pageCards)
        <div class="card-page" @if (! $loop->last) style="page-break-after: always;" @endif>
            <table class="card-grid">
                @foreach (array_chunk($pageCards, 2) as $rowCards)
                    <tr class="card-row">
                        @foreach ($rowCards as $card)
                            <td class="card-cell">
                                <div class="card">
                                    <table class="card-banner">
                                        <tr>
                                            <td class="banner-school">{{ $setting->name }}</td>
                                            <td class="banner-badge">{{ $card['badge'] }}</td>
                                        </tr>
                                    </table>
                                    <table class="card-body">
                                        <tr>
                                            <td class="qr-col">
                                                <img src="{{ $card['qrImage'] }}" alt="QR {{ $card['name'] }}">
                                            </td>
                                            <td class="info-col">
                                                <div class="name">{{ $card['name'] }}</div>
                                                <div class="meta">{{ $card['identifier'] }}</div>
                                                <div class="meta">{{ $card['sub'] }}</div>
                                            </td>
                                        </tr>
                                    </table>
                                    <div class="token">{{ $card['token'] }}</div>
                                </div>
                            </td>
                        @endforeach
                        @if (count($rowCards) === 1)
                            <td class="card-cell"></td>
                        @endif
                    </tr>
                @endforeach
            </table>
        </div>
    @empty
        <div class="empty">Tidak ada data kartu QR.</div>
    @endforelse
</body>
</html>
