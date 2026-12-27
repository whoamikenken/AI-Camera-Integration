<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Emergency Muster Roster</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 10px;
            color: #0f172a;
            background: #ffffff;
            margin: 0;
            padding: 18px;
        }
        .header {
            border-bottom: 2px solid #991b1b;
            padding-bottom: 10px;
            margin-bottom: 14px;
            display: table;
            width: 100%;
        }
        .header-left { display: table-cell; vertical-align: top; }
        .header-right { display: table-cell; text-align: right; vertical-align: top; }
        .title { font-size: 16px; font-weight: bold; color: #991b1b; text-transform: uppercase; }
        .subtitle { font-size: 10px; color: #475569; margin-top: 2px; }
        .summary-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .summary-table td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
            background: #f8fafc;
            width: 20%;
        }
        .metric-label { font-size: 9px; text-transform: uppercase; color: #475569; font-weight: bold; }
        .metric-value { font-size: 15px; font-weight: bold; color: #0f172a; margin-top: 2px; }
        .metric-danger { color: #b91c1c; }
        .metric-success { color: #047857; }
        table.roster { width: 100%; border-collapse: collapse; }
        table.roster th, table.roster td {
            border: 1px solid #cbd5e1;
            padding: 5px 6px;
            text-align: left;
            vertical-align: top;
        }
        table.roster th {
            background: #f1f5f9;
            color: #1e293b;
            font-size: 9px;
            text-transform: uppercase;
        }
        .badge {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 8.5px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .badge-accounted { background: #dcfce7; color: #166534; }
        .badge-unaccounted { background: #fef3c7; color: #92400e; }
        .badge-missing { background: #fee2e2; color: #991b1b; }
        .badge-exempt { background: #e2e8f0; color: #334155; }
        .badge-employee { background: #e0e7ff; color: #3730a3; }
        .badge-visitor { background: #f3e8ff; color: #6b21a8; }
        .footer {
            margin-top: 14px;
            font-size: 8.5px;
            color: #64748b;
            border-top: 1px solid #e2e8f0;
            padding-top: 6px;
        }
        @media print {
            body { background: #ffffff !important; color: #0f172a !important; }
        }
    </style>
</head>
<body>
@php
    $summary = $rosterData['summary'] ?? [];
    $event = $rosterData['active_event'] ?? null;
    $roster = $rosterData['roster'] ?? [];
@endphp

    <div class="header">
        <div class="header-left">
            <div class="title">Emergency Muster Roster</div>
            <div class="subtitle">
                Location: <strong>{{ $rosterData['location_name'] ?? 'All Locations' }}</strong>
                @if($event)
                    &bull; Event #{{ $event['id'] }} ({{ strtoupper((string) $event['type']) }} &mdash; {{ strtoupper((string) $event['status']) }})
                @else
                    &bull; Live Standby Headcount
                @endif
            </div>
        </div>
        <div class="header-right">
            <div><strong>Generated:</strong> {{ $rosterData['generated_at'] ?? now()->toISOString() }}</div>
            @if($event && !empty($event['triggered_at']))
                <div class="subtitle">Triggered: {{ $event['triggered_at'] }}</div>
            @endif
        </div>
    </div>

    <table class="summary-table">
        <tr>
            <td>
                <div class="metric-label">Total On-Premises</div>
                <div class="metric-value">{{ (int) ($summary['total_on_premises'] ?? 0) }}</div>
            </td>
            <td>
                <div class="metric-label">Employees / Visitors</div>
                <div class="metric-value">{{ (int) ($summary['employees_count'] ?? 0) }} / {{ (int) ($summary['visitors_count'] ?? 0) }}</div>
            </td>
            <td>
                <div class="metric-label">Accounted</div>
                <div class="metric-value metric-success">{{ (int) ($summary['accounted_count'] ?? 0) }}</div>
            </td>
            <td>
                <div class="metric-label">Unaccounted</div>
                <div class="metric-value metric-danger">{{ (int) ($summary['unaccounted_count'] ?? 0) }}</div>
            </td>
            <td>
                <div class="metric-label">Missing / Exempt</div>
                <div class="metric-value">{{ (int) ($summary['missing_count'] ?? 0) }} / {{ (int) ($summary['exempt_count'] ?? 0) }}</div>
            </td>
        </tr>
    </table>

    <table class="roster">
        <thead>
            <tr>
                <th style="width: 8%;">Type</th>
                <th style="width: 18%;">Full Name</th>
                <th style="width: 10%;">ID / Badge</th>
                <th style="width: 15%;">Dept / Company</th>
                <th style="width: 12%;">Location</th>
                <th style="width: 13%;">Last Seen</th>
                <th style="width: 10%;">Status</th>
                <th style="width: 14%;">Emergency Contact</th>
            </tr>
        </thead>
        <tbody>
            @forelse($roster as $person)
                @php
                    $status = (string) ($person['muster_status'] ?? 'unaccounted');
                    $type = (string) ($person['subject_type'] ?? 'employee');
                @endphp
                <tr>
                    <td><span class="badge badge-{{ $type }}">{{ strtoupper($type) }}</span></td>
                    <td><strong>{{ $person['name'] ?? 'Unknown' }}</strong></td>
                    <td>{{ $person['code_or_badge'] ?? '—' }}</td>
                    <td>{{ $person['department_or_company'] ?? '—' }}</td>
                    <td>{{ $person['location_name'] ?? 'Unassigned' }}</td>
                    <td>
                        {{ $person['last_seen_at'] ?? '—' }}
                        @if(!empty($person['last_device_name']))
                            <br><span style="color:#64748b;font-size:8.5px;">{{ $person['last_device_name'] }}</span>
                        @endif
                    </td>
                    <td><span class="badge badge-{{ $status }}">{{ strtoupper($status) }}</span></td>
                    <td>
                        {{ $person['emergency_contact_name'] ?? $person['phone'] ?? '—' }}
                        @if(!empty($person['emergency_contact_phone']))
                            <br><span style="color:#475569;font-size:8.5px;">{{ $person['emergency_contact_phone'] }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" style="text-align: center; color: #64748b; padding: 14px;">
                        No personnel or visitors currently recorded on-premises for this location.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        Intelligent AI Camera Hub &bull; Emergency Muster &amp; Facility Lockdown Report &bull; Confidential Safety Record
    </div>
</body>
</html>
