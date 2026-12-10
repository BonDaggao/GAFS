<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Student Roster</title>
    <style>
        @page { margin: 20px; }
        body { font-family: DejaVu Sans, sans-serif; color: #1f2937; font-size: 8px; }
        h1 { margin: 0 0 5px; font-size: 16px; }
        p { margin: 0 0 12px; color: #64748b; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { padding: 5px; border: 1px solid #cbd5e1; text-align: left; overflow-wrap: break-word; }
        th { background: #eff4f8; font-size: 7px; }
        tr { page-break-inside: avoid; }
    </style>
</head>
<body>
    <h1>GAFS A-Watch Student Roster</h1>
    <p>Generated {{ $generatedAt->format('M j, Y g:i A') }}</p>
    <table>
        <thead>
            <tr>
                <th>LRN</th>
                <th>STUDENT'S NAME</th>
                <th>CONTACT #</th>
                <th>EMAIL</th>
                <th>STRAND</th>
                <th>PARENT NAME</th>
                <th>CONTACT #</th>
                <th>EMAIL</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($students as $student)
                <tr>
                    <td>{{ $student['student_number'] }}</td>
                    <td>{{ $student['name'] }}</td>
                    <td>{{ $student['contact_number'] }}</td>
                    <td>{{ $student['email'] }}</td>
                    <td>{{ $student['strand'] }}</td>
                    <td>{{ $student['parent_name'] }}</td>
                    <td>{{ $student['parent_guardian_number'] }}</td>
                    <td>{{ $student['parent_email'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8">No students found.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
