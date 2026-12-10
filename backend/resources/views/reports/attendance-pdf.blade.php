<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Attendance Report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #1f2937; font-size: 10px; }
        h1 { margin: 0 0 4px; font-size: 20px; }
        h2 { margin: 18px 0 8px; font-size: 14px; }
        h3 { margin: 0 0 6px; font-size: 12px; }
        .muted { color: #64748b; }
        .meta { margin: 0 0 16px; }
        .summary { width: 100%; margin-bottom: 16px; border-collapse: collapse; }
        .summary td { padding: 8px; border: 1px solid #dbe2ea; text-align: center; }
        .summary strong { display: block; font-size: 14px; }
        .student-card { margin: 12px 0 16px; page-break-inside: avoid; }
        .student-info { width: 100%; margin-bottom: 6px; border-collapse: collapse; }
        .student-info td { padding: 5px 7px; border: 1px solid #dbe2ea; }
        .gate-scans { width: 100%; border-collapse: collapse; }
        .gate-scans th, .gate-scans td { padding: 6px 7px; border: 1px solid #dbe2ea; text-align: left; }
        .gate-scans th { background: #eff4f8; }
        table.records { width: 100%; border-collapse: collapse; }
        .records th, .records td { padding: 7px; border: 1px solid #dbe2ea; text-align: left; }
        .records th { background: #eff4f8; }
        .empty { padding: 16px; text-align: center; color: #64748b; }
    </style>
</head>
<body>
    <h1>GAFS A-Watch Attendance Report</h1>
    <p class="meta muted">
        Teacher: {{ $teacher->name }}
        &nbsp;|&nbsp; Period: {{ $filters['from'] ?? 'Any date' }} to {{ $filters['to'] ?? 'Any date' }}
        &nbsp;|&nbsp; Generated: {{ $generatedAt->format('M j, Y g:i A') }}
    </p>

    <h2>Student Information &amp; Gate Scans</h2>
    @forelse ($gateReports as $report)
        <div class="student-card">
            <h3>{{ $report['student']->user?->name ?? 'Unknown student' }}</h3>
            <table class="student-info">
                <tr>
                    <td><strong>LRN:</strong> {{ $report['student']->student_number }}</td>
                    <td><strong>Grade:</strong> {{ $report['student']->grade_level }}</td>
                    <td><strong>Section:</strong> {{ $report['student']->section?->name ?? '—' }}</td>
                </tr>
            </table>
            @if ($report['days']->isNotEmpty())
                <table class="gate-scans">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Morning In</th>
                            <th>Morning Out</th>
                            <th>Afternoon In</th>
                            <th>Afternoon Out</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($report['days'] as $day)
                            <tr>
                                <td>{{ \Carbon\Carbon::parse($day['date'])->format('M j, Y') }}</td>
                                <td>{{ $day['morning_in'] ?? '—' }}</td>
                                <td>{{ $day['morning_out'] ?? '—' }}</td>
                                <td>{{ $day['afternoon_in'] ?? '—' }}</td>
                                <td>{{ $day['afternoon_out'] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p class="empty">No gate scans found for the selected period.</p>
            @endif
        </div>
    @empty
        <p class="empty">No student records match the selected filters.</p>
    @endforelse

    <h2>Class Attendance Summary</h2>
    @if (!empty($filters['subject']) || !empty($filters['student']))
        <p class="meta muted">
            @if (!empty($filters['subject']))
                Subject: {{ $filters['subject'] }}
            @endif
            @if (!empty($filters['student']))
                &nbsp; Student search: {{ $filters['student'] }}
            @endif
        </p>
    @endif

    <table class="summary">
        <tr>
            <td><strong>{{ $summary['total'] }}</strong>Total records</td>
            <td><strong>{{ $summary['present'] }}</strong>Present</td>
            <td><strong>{{ $summary['late'] }}</strong>Late</td>
            <td><strong>{{ $summary['absent'] }}</strong>Absent</td>
        </tr>
    </table>
    @if ($studentSummaries->isEmpty())
        <p class="empty">No attendance records match the selected filters.</p>
    @else
        @foreach ($studentSummaries as $studentSummary)
            <h3>{{ $studentSummary['student']?->user?->name ?? 'Unknown student' }}</h3>
            <table class="summary">
                <tr>
                    <td><strong>{{ $studentSummary['summary']['total'] }}</strong>Total records</td>
                    <td><strong>{{ $studentSummary['summary']['present'] }}</strong>Present</td>
                    <td><strong>{{ $studentSummary['summary']['late'] }}</strong>Late</td>
                    <td><strong>{{ $studentSummary['summary']['absent'] }}</strong>Absent</td>
                </tr>
            </table>
            <table class="records">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Program Block</th>
                        <th>Subject</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($studentSummary['records'] as $record)
                        <tr>
                            <td>{{ $record->classSession?->session_date?->format('M j, Y') ?? '—' }}</td>
                            <td>{{ $record->classSession?->section?->name ?? '—' }}</td>
                            <td>{{ $record->classSession?->subject?->name ?? '—' }}</td>
                            <td>{{ ucfirst($record->status) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
    @endif
</body>
</html>
