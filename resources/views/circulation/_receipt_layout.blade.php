<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $title }}</title>
<link rel="stylesheet" href="{{ asset('css/app.css') }}"><style>body{background:#f4f6f9}</style></head>
<body>
<div class="no-print text-center" style="padding:1rem"><button class="btn primary" onclick="window.print()">🖨 Print</button> <button class="btn" onclick="window.close()">Close</button></div>
<div class="receipt {{ setting('receipt_width') === 'a4' ? 'a4' : 'thermal' }}">
    <div class="center"><strong style="font-size:1.1em">{{ setting('library_name') }}</strong><br>{{ setting('library_address') }}<br>
        {{ setting('library_phone') }} {{ setting('library_email') }}</div>
    <hr><div class="center"><strong>{{ $title }}</strong></div><hr>
    {{ $slot }}
    <hr><div class="center"><small>{{ setting('receipt_footer') }}</small><br><small>Printed {{ now()->format('M d, Y H:i') }}</small></div>
</div>
<script>if (location.search.includes('autoprint')) window.print();</script>
</body></html>
