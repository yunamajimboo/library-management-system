<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Library card · {{ $member->full_name }}</title>
<link rel="stylesheet" href="{{ asset('css/app.css') }}">
<style>body{background:#fff;padding:20px}.lc{width:86mm;height:54mm;border:1px solid #98a2b3;border-radius:10px;padding:10px 12px;display:flex;flex-direction:column;justify-content:space-between}</style></head>
<body>
<div class="no-print actions" style="margin-bottom:12px"><button class="btn primary" onclick="window.print()">Print</button> <a class="btn" href="{{ route('members.show', $member) }}">Back</a></div>
<div class="lc">
    <div style="display:flex;justify-content:space-between"><strong>{{ setting('library_name') }}</strong><small>{{ $member->membershipType->name }}</small></div>
    <div style="display:flex;gap:10px;align-items:center">
        <img src="{{ route('codes.qr', $member->member_code) }}" style="width:70px;height:70px" alt="">
        <div><div style="font-size:15px;font-weight:700">{{ $member->full_name }}</div><div class="mono">{{ $member->member_code }}</div><small>Valid until {{ $member->expires_at->format('M d, Y') }}</small></div>
    </div>
    <img src="{{ route('codes.barcode', $member->member_code) }}" style="height:34px;align-self:center" alt="">
</div>
</body></html>
