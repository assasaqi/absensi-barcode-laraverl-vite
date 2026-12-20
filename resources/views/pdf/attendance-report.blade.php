<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        @page {
            margin: {{ !empty($isMatrix) ? '10mm 8mm' : '12mm 12mm' }};
        }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            color: #1f1f1f;
            margin: 0;
        }
        .kop {
            border-bottom: 2px solid #2f5d18;
            padding-bottom: 8px;
            margin-bottom: 12px;
            display: table;
            width: 100%;
        }
        .kop-logo {
            display: table-cell;
            width: 52px;
            vertical-align: middle;
            padding-right: 10px;
        }
        .kop-logo img {
            width: 46px;
            height: 46px;
            object-fit: contain;
        }
        .kop-text {
            display: table-cell;
            vertical-align: middle;
        }
        .kop h1 {
            margin: 0;
            font-size: 15px;
            color: #2f5d18;
        }
        .kop p {
            margin: 2px 0 0;
            font-size: 9.5px;
            color: #2a4718;
        }
        .meta {
            margin-bottom: 10px;
            font-size: 10px;
            line-height: 1.45;
        }
        .meta-title {
            font-size: 12px;
            font-weight: bold;
            color: #1f1f1f;
        }
        table.report-grid {
            width: 100%;
            max-width: 100%;
            border-collapse: collapse;
            border: 1px solid #000000;
            table-layout: auto;
        }
        table.report-grid thead {
            display: table-header-group;
        }
        table.report-grid tfoot {
            display: table-footer-group;
        }
        table.report-grid tr {
            page-break-inside: avoid;
            page-break-after: auto;
        }
        table.report-grid th,
        table.report-grid td {
            border: 1px solid #000000;
            padding: 4px 6px;
            text-align: left;
            vertical-align: middle;
            box-sizing: border-box;
            page-break-inside: avoid;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        table.report-grid th {
            background-color: #f0f4f9;
            font-weight: bold;
            color: #1f1f1f;
        }
        table.report-grid tbody tr:nth-child(even) td {
            background-color: #fafbfd;
        }
        table.report-grid tfoot td {
            background-color: #f0f4f9;
            font-weight: bold;
            color: #1f1f1f;
        }
        .col-center {
            text-align: center !important;
            white-space: nowrap;
        }
        .col-right {
            text-align: right !important;
            white-space: nowrap;
        }
        table.report-grid td.col-right {
            font-weight: normal;
        }
        table.matrix-table {
            font-size: 7px;
            table-layout: fixed;
        }
        table.matrix-table th,
        table.matrix-table td {
            padding: 3px 1px;
            text-align: center;
            vertical-align: middle;
        }
        table.matrix-table th.col-left,
        table.matrix-table td.col-left {
            text-align: left;
            padding: 3px 4px;
            word-wrap: break-word;
        }
        table.matrix-table th.matrix-head-off {
            background-color: #fce8e6;
            color: #c5221f;
        }
        table.matrix-table .code-H { color: #137333; background-color: #e6f4ea; font-weight: bold; }
        table.matrix-table .code-T { color: #b06000; background-color: #fef7e0; font-weight: bold; }
        table.matrix-table .code-S,
        table.matrix-table .code-I,
        table.matrix-table .code-D { color: #0b57d0; background-color: #e8f0fe; font-weight: bold; }
        table.matrix-table .code-A { color: #c5221f; background-color: #fce8e6; font-weight: bold; }
        table.matrix-table .code-L { color: #747775; background-color: #f1f3f4; font-weight: bold; }
        .summary-note {
            margin-top: 8px;
            padding: 5px 8px;
            background-color: #f0f4f9;
            border: 1px solid #000000;
            font-size: 9px;
            font-weight: bold;
            color: #1f1f1f;
        }
        .legend {
            margin-top: 7px;
            font-size: 8.5px;
            color: #2a4718;
        }
        .signature-row {
            margin-top: 22px;
            display: table;
            width: 100%;
            page-break-inside: avoid;
        }
        .signature-col-left {
            display: table-cell;
            width: 55%;
            vertical-align: top;
        }
        .signature-col-right {
            display: table-cell;
            width: 45%;
            vertical-align: top;
        }
        .signature-box {
            width: 230px;
            text-align: left;
        }
        .signature-col-right .signature-box {
            margin-left: auto;
        }
        .signature-space {
            height: 46px;
        }
        .report-page-break {
            page-break-after: always;
        }
        body.compact-daily {
            font-size: 9px;
        }
        body.compact-daily .kop {
            padding-bottom: 6px;
            margin-bottom: 8px;
        }
        body.compact-daily .kop-logo img {
            width: 40px;
            height: 40px;
        }
        body.compact-daily .kop h1 {
            font-size: 13px;
        }
        body.compact-daily .meta {
            margin-bottom: 7px;
            font-size: 9px;
            line-height: 1.35;
        }
        body.compact-daily .meta-title {
            font-size: 11px;
        }
        body.compact-daily table.report-grid th,
        body.compact-daily table.report-grid td {
            padding: 2.5px 5px;
            line-height: 1.25;
        }
        body.compact-daily .summary-note {
            margin-top: 6px;
            padding: 4px 7px;
            font-size: 8.5px;
        }
        body.compact-daily .signature-row {
            margin-top: 12px;
        }
        body.compact-daily .signature-space {
            height: 34px;
        }
    </style>
</head>
<body class="{{ !empty($documentPages) ? 'compact-daily' : '' }}">
    @php
        $pages = !empty($documentPages)
            ? $documentPages
            : [[
                'title' => $title,
                'periodLabel' => $periodLabel,
                'targetLabel' => $targetLabel,
                'headers' => $headers,
                'rows' => $rows,
                'summaryRow' => $summaryRow,
                'summaryNote' => $summaryNote,
                'isMatrix' => $isMatrix ?? false,
                'legend' => $legend ?? null,
                'centerCols' => $centerCols ?? [],
                'rightCols' => $rightCols ?? [],
                'offDayCols' => $offDayCols ?? [],
                'homeroomSignatory' => $homeroomSignatory ?? null,
            ]];
    @endphp

    @foreach ($pages as $page)
        @php
            $pageTitle = $page['title'] ?? $title;
            $pagePeriodLabel = $page['periodLabel'] ?? $periodLabel;
            $pageTargetLabel = $page['targetLabel'] ?? $targetLabel;
            $pageHeaders = $page['headers'] ?? $headers;
            $pageRows = $page['rows'] ?? $rows;
            $pageSummaryRow = $page['summaryRow'] ?? $summaryRow;
            $pageSummaryNote = $page['summaryNote'] ?? $summaryNote;
            $pageLegend = $page['legend'] ?? $legend ?? null;
            $pageMatrixMode = !empty($page['isMatrix'] ?? $isMatrix ?? false);
            $pageHomeroomSignatory = $page['homeroomSignatory'] ?? $homeroomSignatory ?? null;

            $centerMap = array_flip($page['centerCols'] ?? $centerCols ?? []);
            $rightMap = array_flip($page['rightCols'] ?? $rightCols ?? []);
            $offDayMap = array_flip($page['offDayCols'] ?? $offDayCols ?? []);
            $matrixMode = $pageMatrixMode;
            $leftCount = 0;
            if ($matrixMode) {
                foreach ($pageHeaders as $header) {
                    if (in_array((string) $header, ['No', 'Nama', 'NISN', 'Jabatan', 'Kelas'], true)) {
                        $leftCount++;
                        continue;
                    }
                    break;
                }
            }
            $dayColCount = 0;
            if ($matrixMode) {
                foreach ($pageHeaders as $header) {
                    if (ctype_digit((string) $header)) {
                        $dayColCount++;
                    }
                }
            }
            $matrixSummaryStart = $leftCount + $dayColCount;
            $lastIdx = count($pageHeaders) - 1;
        @endphp

        <div class="report-page {{ $loop->last ? '' : 'report-page-break' }}">
            <div class="kop">
                @if (!empty($logoDataUri))
                    <div class="kop-logo">
                        <img src="{{ $logoDataUri }}" alt="Logo {{ $setting->name }}">
                    </div>
                @endif
                <div class="kop-text">
                    <h1>{{ $setting->name }}</h1>
                    <p>
                        {{ $setting->address ?: ($setting->npsn ? 'NPSN: ' . $setting->npsn : '-') }}@if ($setting->address && $setting->npsn) | NPSN: {{ $setting->npsn }}@endif
                    </p>
                </div>
            </div>

            <div class="meta">
                <div class="meta-title">{{ $pageTitle }}</div>
                <div>{{ $pagePeriodLabel }} | Sasaran: {{ $pageTargetLabel }} | Dicetak: {{ $printedAt }}</div>
            </div>

    <table class="report-grid {{ $matrixMode ? 'matrix-table' : '' }}">
        <thead>
            <tr>
                @foreach ($pageHeaders as $idx => $header)
                    @php
                        $colStyle = '';
                        $colClass = '';
                        if ($matrixMode) {
                            if ($idx < $leftCount) {
                                $colClass = ($header === 'No') ? 'col-center' : 'col-left';
                                $colStyle = $header === 'No' ? 'width: 18px;' : ($header === 'Nama' ? 'width: 100px;' : 'width: 62px;');
                            } elseif ($idx === $lastIdx) {
                                $colClass = 'col-right';
                                $colStyle = 'width: 26px;';
                            } elseif (isset($offDayMap[$idx])) {
                                $colClass = 'matrix-head-off';
                            }
                        } elseif (isset($centerMap[$idx])) {
                            $colClass = 'col-center';
                        } elseif (isset($rightMap[$idx])) {
                            $colClass = 'col-right';
                        }
                    @endphp
                    <th class="{{ $colClass }}" @if ($colStyle) style="{{ $colStyle }}" @endif>{{ $header }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($pageRows as $row)
                <tr>
                    @foreach ($row as $idx => $cell)
                        @php
                            $cellClass = '';
                            if ($matrixMode) {
                                if ($idx < $leftCount) {
                                    $cellClass = (($pageHeaders[$idx] ?? '') === 'No') ? 'col-center' : 'col-left';
                                } elseif ($idx === $lastIdx) {
                                    $cellClass = 'col-right';
                                } elseif ($idx >= $matrixSummaryStart) {
                                    $cellClass = 'col-center';
                                } elseif (in_array((string) $cell, ['H', 'T', 'S', 'I', 'D', 'A', 'L'], true)) {
                                    $cellClass = 'code-' . $cell;
                                }
                            } elseif (isset($centerMap[$idx])) {
                                $cellClass = 'col-center';
                            } elseif (isset($rightMap[$idx])) {
                                $cellClass = 'col-right';
                            }
                        @endphp
                        <td class="{{ $cellClass }}">{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ max(1, count($pageHeaders)) }}" class="col-center">Tidak ada data pada periode yang dipilih.</td>
                </tr>
            @endforelse
        </tbody>
        @if (!empty($pageSummaryRow))
            <tfoot>
                <tr>
                    @foreach ($pageSummaryRow as $idx => $cell)
                        @php
                            $footClass = '';
                            if ($matrixMode) {
                                if ($idx === 1) {
                                    $footClass = 'col-left';
                                } elseif ($idx === $lastIdx) {
                                    $footClass = 'col-right';
                                } elseif ($idx >= $matrixSummaryStart) {
                                    $footClass = 'col-center';
                                }
                            } elseif ($idx === 1) {
                                $footClass = '';
                            } elseif (isset($centerMap[$idx])) {
                                $footClass = 'col-center';
                            } elseif (isset($rightMap[$idx])) {
                                $footClass = 'col-right';
                            }
                        @endphp
                        <td class="{{ $footClass }}">{{ $cell }}</td>
                    @endforeach
                </tr>
            </tfoot>
        @endif
    </table>

    @if (!empty($pageSummaryNote))
        <div class="summary-note">{{ $pageSummaryNote }}</div>
    @endif

    @if (!empty($pageLegend))
        <div class="legend">{{ $pageLegend }}</div>
    @endif

    <div class="signature-row">
        <div class="signature-col-left">
            @if (!empty($pageHomeroomSignatory))
                <div class="signature-box">
                    <div>&nbsp;</div>
                    <div>Wali Kelas {{ $pageHomeroomSignatory['className'] }},</div>
                    <div class="signature-space"></div>
                    <div><strong>{{ $pageHomeroomSignatory['name'] }}</strong></div>
                    @if (!empty($pageHomeroomSignatory['nip']))
                        <div>PegID. {{ $pageHomeroomSignatory['nip'] }}</div>
                    @endif
                </div>
            @endif
        </div>
        <div class="signature-col-right">
            <div class="signature-box">
                <div>{{ $signedDate }}</div>
                <div>Mengetahui, {{ $principalTitle }}</div>
                <div class="signature-space"></div>
                <div><strong>{{ $setting->principal_name }}</strong></div>
                @if ($setting->principal_nip)
                    <div>PegID. {{ $setting->principal_nip }}</div>
                @endif
            </div>
        </div>
    </div>
        </div>
    @endforeach
</body>
</html>
