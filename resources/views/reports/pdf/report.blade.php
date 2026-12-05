{{--
    A4 report artifact.

    Dompdf renders HTML and CSS, not JavaScript, so the Chart.js visuals from the
    analytics screens cannot appear here. Everything below is measured server
    side and stated as a number with its own units.

    Two rules this template exists to enforce:

    - The period printed at the top is derived from the dates the rows were
      actually filtered by, not from a typed-in label.
    - Every figure says what it is a figure of. "Outstanding" that quietly nets
      off insurance credit is a different number from "outstanding" that does
      not, and the notes say which one this is.
--}}
@php
    $money = fn ($v) => 'PHP '.number_format((float) $v, 2);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report->report_name }}</title>
    <style>
        @page {
            margin: 26mm 14mm 20mm 14mm;
            /* Footer is drawn on every page, not just the last. */
            @bottom-center {
                content: "Page " counter(page) " of " counter(pages);
                font-family: DejaVu Sans, sans-serif;
                font-size: 8pt;
                color: #6b7280;
            }
            @bottom-left {
                content: "{{ config('app.name') }} - generated report";
                font-family: DejaVu Sans, sans-serif;
                font-size: 8pt;
                color: #9ca3af;
            }
        }

        * { box-sizing: border-box; }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9pt;
            color: #111827;
            margin: 0;
            line-height: 1.45;
        }

        /* ---- Letterhead ---- */

        .letterhead {
            border-bottom: 2.5pt solid #15803D;
            padding-bottom: 8pt;
            margin-bottom: 14pt;
        }
        .letterhead table { width: 100%; border-collapse: collapse; }
        .letterhead td { vertical-align: top; }
        .hosp-name { font-size: 14pt; font-weight: bold; color: #15803D; letter-spacing: .5pt; }
        .hosp-meta { font-size: 8pt; color: #6b7280; line-height: 1.5; }
        .doc-title { font-size: 13pt; font-weight: bold; text-align: right; }
        .doc-sub { font-size: 8pt; color: #6b7280; text-align: right; }

        /* ---- Metadata ---- */

        .meta { width: 100%; border-collapse: collapse; margin-bottom: 12pt; }
        .meta td { font-size: 8.5pt; padding: 2pt 0; vertical-align: top; }
        .meta .label { color: #6b7280; width: 78pt; }
        .meta .value { font-weight: bold; }

        /* ---- KPI strip ---- */

        .kpis { width: 100%; border-collapse: separate; border-spacing: 5pt 0; margin: 0 0 14pt -5pt; }
        .kpi {
            border: .8pt solid #e5e7eb;
            border-radius: 4pt;
            padding: 7pt 8pt;
            width: 25%;
            background: #f9fafb;
        }
        .kpi .k-label { font-size: 7.5pt; text-transform: uppercase; letter-spacing: .4pt; color: #6b7280; }
        .kpi .k-value { font-size: 12pt; font-weight: bold; margin-top: 2pt; }
        .kpi.danger .k-value { color: #dc2626; }
        .kpi.success .k-value { color: #059669; }
        .kpi.warning .k-value { color: #b45309; }

        /* ---- Data table ---- */

        h2.section {
            font-size: 10pt;
            margin: 0 0 6pt;
            padding-bottom: 3pt;
            border-bottom: .8pt solid #e5e7eb;
            text-transform: uppercase;
            letter-spacing: .5pt;
            color: #374151;
        }

        table.data { width: 100%; border-collapse: collapse; }
        table.data thead th {
            background: #f3f4f6;
            border-bottom: 1pt solid #d1d5db;
            font-size: 7.5pt;
            text-transform: uppercase;
            letter-spacing: .3pt;
            color: #374151;
            padding: 5pt 4pt;
            text-align: left;
        }
        table.data tbody td {
            border-bottom: .5pt solid #f3f4f6;
            padding: 4pt;
            font-size: 8.5pt;
        }
        table.data tbody tr:nth-child(even) td { background: #fcfcfd; }
        table.data td.num { text-align: right; }
        table.data .muted { color: #6b7280; }

        .empty { padding: 18pt 0; text-align: center; color: #6b7280; font-style: italic; }

        /* ---- Notes ---- */

        .notes { margin-top: 14pt; border-top: .8pt solid #e5e7eb; padding-top: 7pt; }
        .notes h3 { font-size: 8.5pt; margin: 0 0 4pt; text-transform: uppercase; letter-spacing: .4pt; color: #374151; }
        .notes ul { margin: 0; padding-left: 12pt; }
        .notes li { font-size: 8pt; color: #6b7280; margin-bottom: 2.5pt; }

        .truncation {
            margin-top: 8pt;
            padding: 6pt 8pt;
            border: .8pt solid #fde68a;
            background: #fffbeb;
            font-size: 8pt;
            color: #92400e;
            border-radius: 3pt;
        }

        .signoff { margin-top: 20pt; width: 100%; border-collapse: collapse; }
        .signoff td { width: 50%; padding-top: 22pt; }
        .signoff .line { border-top: .8pt solid #9ca3af; padding-top: 3pt; font-size: 7.5pt; color: #6b7280; }
    </style>
</head>
<body>

    <div class="letterhead">
        <table>
            <tr>
                <td style="width: 62%">
                    <div class="hosp-name">{{ $hospital['name'] }}</div>
                    <div class="hosp-meta">
                        {{ $hospital['address'] }}<br>
                        Tel. No.: {{ $hospital['phone'] }} &nbsp;|&nbsp; TIN: {{ $hospital['tin'] }}
                    </div>
                </td>
                <td style="width: 38%">
                    <div class="doc-title">{{ $dataset['label'] }}</div>
                    <div class="doc-sub">{{ Str::upper($format) }} document</div>
                    <div class="doc-sub">Ref: {{ $report->id }}-{{ str_pad((string) $report->id, 4, '0', STR_PAD_LEFT) }}</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="meta">
        <tr>
            <td class="label">Report</td>
            <td class="value">{{ $report->report_name }}</td>
        </tr>
        <tr>
            <td class="label">Period</td>
            <td class="value">{{ $dataset['window']->label() }}</td>
        </tr>
        <tr>
            <td class="label">Generated</td>
            <td class="value">{{ $generatedAt->format('F d, Y \a\t g:i A') }}</td>
        </tr>
        <tr>
            <td class="label">Prepared by</td>
            <td class="value">{{ $report->generated_by ?: 'System' }}</td>
        </tr>
        <tr>
            <td class="label">Rows</td>
            <td class="value">{{ number_format($dataset['rowCount']) }} record(s)</td>
        </tr>
    </table>

    @if (! empty($dataset['kpis']))
        <table class="kpis">
            <tr>
                @foreach ($dataset['kpis'] as $kpi)
                    <td class="kpi {{ $kpi['tone'] ?? '' }}">
                        <div class="k-label">{{ $kpi['label'] }}</div>
                        <div class="k-value">{{ $kpi['value'] }}</div>
                    </td>
                @endforeach
            </tr>
        </table>
    @endif

    <h2 class="section">{{ $dataset['label'] }} &mdash; detail</h2>

    <table class="data">
        <thead>
            <tr>
                @foreach ($dataset['columns'] as $column)
                    <th class="{{ ($column['numeric'] ?? false) ? 'num' : '' }}">{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($dataset['rows'] as $row)
                <tr>
                    @foreach ($dataset['columns'] as $column)
                        <td class="{{ ($column['numeric'] ?? false) ? 'num' : '' }}">{{ $row[$column['key']] ?? '-' }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($dataset['columns']) }}" class="empty">
                        No records fell inside this period.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @if ($dataset['truncated'])
        <div class="truncation">
            <strong>Truncated:</strong> this report lists the first {{ number_format(\App\Services\ReportBuilder::MAX_ROWS) }}
            matching records. Narrow the period to see the remainder - totals shown above cover the full period,
            not only the rows printed here.
        </div>
    @endif

    @if (! empty($dataset['notes']))
        <div class="notes">
            <h3>Notes on these figures</h3>
            <ul>
                @foreach ($dataset['notes'] as $note)
                    <li>{{ $note }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <table class="signoff">
        <tr>
            <td><div class="line">Prepared by (System)</div></td>
            <td><div class="line">Reviewed by</div></td>
        </tr>
    </table>

</body>
</html>