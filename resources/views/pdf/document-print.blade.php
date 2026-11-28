<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $document->document_code }}</title>
    <style>
        @page { margin: 10mm; }
        body { font-family: DejaVu Sans, sans-serif; margin: 0; padding: 0; color: #111827; }
        .header { font-size: 10px; color: #4b5563; border-bottom: 1px solid #e5e7eb; padding-bottom: 4px; margin-bottom: 8px; }
        .img-wrap { text-align: center; }
        .img-fit { max-width: 100%; max-height: 255mm; height: auto; width: auto; }
        .img-actual { width: auto; height: auto; max-width: 100%; }
        .grayscale { filter: grayscale(100%); }
    </style>
</head>
<body>
    <div class="header">
        <strong>{{ $document->document_code }}</strong> — {{ $document->title }}
        @if ($document->patient) | Patient: {{ $document->patient->full_name }} ({{ $document->patient->patient_code }}) @endif
        @if ($document->hospital) | {{ $document->hospital->name }} @endif
        @if ($document->document_date) | {{ $document->document_date->format('Y-m-d') }} ({{ $document->document_date_bs }} BS) @endif
    </div>
    <div class="img-wrap">
        <img src="{{ $dataUri }}" class="{{ $fit === 'actual' ? 'img-actual' : 'img-fit' }} {{ $grayscale ? 'grayscale' : '' }}" alt="Document">
    </div>
</body>
</html>
