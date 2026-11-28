<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $patient->patient_code }} - Medical History</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; }
        h1 { font-size: 18px; margin-bottom: 4px; color: #0f172a; }
        .meta { font-size: 10px; color: #4b5563; margin-bottom: 16px; border-bottom: 2px solid #0ea5e9; padding-bottom: 8px; }
        .encounter { margin-bottom: 14px; border: 1px solid #d1d5db; border-radius: 4px; padding: 10px; }
        .encounter-title { font-weight: bold; font-size: 12px; color: #0369a1; margin-bottom: 6px; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { border: 1px solid #e5e7eb; padding: 5px 6px; text-align: left; font-size: 10px; }
        th { background-color: #f3f4f6; }
    </style>
</head>
<body>
    <h1>Patient Medical Document History</h1>
    <div class="meta">
        <strong>Patient:</strong> {{ $patient->full_name }} ({{ $patient->patient_code }}) |
        <strong>Gender:</strong> {{ ucfirst($patient->gender) }} |
        <strong>Phone:</strong> {{ $patient->phone ?? '—' }} |
        <strong>District:</strong> {{ $patient->district ?? '—' }}<br>
        <strong>Generated:</strong> {{ $generatedAt->format('Y-m-d H:i') }}
    </div>

    @forelse ($patient->encounters as $encounter)
        <div class="encounter">
            <div class="encounter-title">
                {{ \App\Services\Nepal\BikramSambatService::formatDisplayDate($encounter->visit_date, $encounter->visit_date_bs) }}
                — {{ $encounter->hospital?->name }} ({{ strtoupper($encounter->visit_type) }})
            </div>
            <div>
                Encounter ID: {{ $encounter->encounter_code }}
                @if ($encounter->hospital_registration_no) | Reg No: {{ $encounter->hospital_registration_no }} @endif
                @if ($encounter->doctor_name) | Doctor: {{ $encounter->doctor_name }} @endif
            </div>
            @if ($encounter->documents->isNotEmpty())
                <table>
                    <thead>
                        <tr>
                            <th>Doc ID</th>
                            <th>Title</th>
                            <th>Category</th>
                            <th>Bill / Report #</th>
                            <th>Amount</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($encounter->documents as $doc)
                            <tr>
                                <td>{{ $doc->document_code }}</td>
                                <td>{{ $doc->title }}</td>
                                <td>{{ $doc->category?->name ?? '—' }}</td>
                                <td>{{ $doc->bill_number ?: ($doc->report_number ?: '—') }}</td>
                                <td>{{ $doc->total_amount !== null ? \App\Services\Nepal\BikramSambatService::formatNpr($doc->total_amount) : '—' }}</td>
                                <td>{{ ucfirst($doc->verification_status) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @empty
        <p>No hospital visits recorded.</p>
    @endforelse
</body>
</html>
