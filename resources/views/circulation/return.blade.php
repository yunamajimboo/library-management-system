@extends('layouts.app')
@section('title', 'Check-in / Return')
@section('content')
<div class="page-head"><div><h1>Book return (check-in)</h1><div class="sub">Scan each returned book. Overdue fines and condition charges are calculated automatically; you can adjust charges before saving.</div></div></div>
<form method="post" action="{{ route('return') }}" id="return-form" data-no-lock>
@csrf
<div class="card">
    <div class="scan" style="max-width:640px"><input type="text" id="scan" placeholder="Scan barcode / accession number" autocomplete="off" autofocus value="{{ $prefill }}">
        <button class="btn" type="button" id="scan-btn">Find loan</button></div>
    <div id="msg" class="mt-1"></div>
</div>
<div class="card flush">
    <div class="card-head"><h2>Books being returned</h2><div id="member-info" class="muted"></div></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Book</th><th>Borrowed / due</th><th>Overdue</th><th>Condition</th><th class="num">Overdue fine</th><th>Condition charge</th><th>Remarks</th><th></th></tr></thead>
        <tbody id="items"><tr><td colspan="8" class="empty">Scan a book to begin.</td></tr></tbody>
        <tfoot><tr><td colspan="4">Total charges</td><td class="num" id="tot-fine">0.00</td><td class="num" id="tot-cond">0.00</td><td colspan="2" id="tot-all"></td></tr></tfoot>
    </table></div>
    <div style="padding:1rem 1.2rem;display:flex;gap:1rem;align-items:center;flex-wrap:wrap">
        <input type="text" name="notes" placeholder="Notes (optional)" maxlength="255" style="max-width:420px">
        <div class="spacer" style="flex:1"></div>
        <button class="btn primary lg" type="submit" id="submit" disabled>Complete return</button>
    </div>
    <div id="others" style="padding:0 1.2rem 1rem"></div>
</div>
</form>
@endsection
@push('scripts')
<script>
(() => {
    const $ = (id) => document.getElementById(id);
    const items = new Map(); let memberId = null;
    const conditions = @json(\App\Models\ReturnDetail::CONDITIONS);
    const find = async () => {
        const code = $('scan').value.trim(); if (!code) return; $('scan').value = '';
        if ([...items.values()].some(i => i.barcode === code || i.accession === code)) { $('msg').innerHTML = '<div class="flash warning">Already in the list.</div>'; return; }
        try {
            const d = await lms.get(@json(route('lookup.loan')) + '?barcode=' + encodeURIComponent(code));
            const l = d.loan;
            if (memberId && memberId !== l.member_id) { $('msg').innerHTML = `<div class="flash error">${lms.esc(l.accession)} belongs to ${lms.esc(l.member)}. Finish this member's return first.</div>`; return; }
            memberId = l.member_id; l.condition = 'good'; l.charge = 0; items.set(l.id, l); $('msg').innerHTML = ''; render();
        } catch (e) { $('msg').innerHTML = `<div class="flash error">${lms.esc(e.message)}</div>`; }
        $('scan').focus();
    };
    const render = () => {
        const list = [...items.values()];
        if (!list.length) { memberId = null; }
        $('items').innerHTML = list.length ? list.map(l => `<tr data-id="${l.id}">
            <td><strong>${lms.esc(l.title)}</strong><br><span class="mono">${lms.esc(l.accession)}</span> · <a href="${l.transaction_url}" target="_blank" class="mono">${lms.esc(l.transaction)}</a></td>
            <td class="nowrap">${lms.esc(l.borrowed)}<br><small>due ${lms.esc(l.due)}</small></td>
            <td>${l.overdue_days ? `<span class="badge overdue">${l.overdue_days} day(s)</span><br><small>${l.chargeable_days} charged × ${lms.money(l.rate)} (grace ${l.grace})</small>` : '<span class="badge good">On time</span>'}</td>
            <td><select name="items[${l.id}][condition]" data-cond>${Object.entries(conditions).map(([k, v]) => `<option value="${k}" ${k === l.condition ? 'selected' : ''}>${v}</option>`).join('')}</select></td>
            <td class="num">${lms.money(l.fine)}</td>
            <td><input type="number" step="0.01" min="0" name="items[${l.id}][charge]" value="${l.charge.toFixed(2)}" data-charge ${l.condition === 'good' ? 'readonly' : ''} style="max-width:120px"></td>
            <td><input type="text" name="items[${l.id}][remarks]" maxlength="255" placeholder="Remarks"></td>
            <td><button type="button" class="btn sm ghost" data-remove>✕</button></td></tr>`).join('') : '<tr><td colspan="8" class="empty">Scan a book to begin.</td></tr>';
        const fine = list.reduce((s, l) => s + l.fine, 0), cond = list.reduce((s, l) => s + (l.condition === 'good' ? 0 : l.charge), 0);
        $('tot-fine').textContent = lms.money(fine); $('tot-cond').textContent = lms.money(cond); $('tot-all').innerHTML = `<strong>${lms.money(fine + cond)}</strong>`;
        $('submit').disabled = !list.length;
        $('submit').textContent = list.length ? `Complete return (${list.length})` : 'Complete return';
        const f = list[0];
        $('member-info').innerHTML = f ? `Borrower: <a href="${f.member_url}" target="_blank">${lms.esc(f.member)}</a> <span class="mono">${lms.esc(f.member_code)}</span>` : '';
        const others = list.flatMap(l => l.others).filter(o => !list.some(l => l.barcode === o.barcode));
        $('others').innerHTML = others.length ? '<small class="muted">Still on loan in the same transaction (partial return): ' + [...new Map(others.map(o => [o.barcode, o])).values()].map(o => `<a href="#" data-scan="${lms.esc(o.barcode)}">${lms.esc(o.title)} (${lms.esc(o.barcode)})</a>`).join(', ') + '</small>' : '';
    };
    document.addEventListener('change', (e) => {
        const tr = e.target.closest('tr[data-id]'); if (!tr) return; const l = items.get(Number(tr.dataset.id));
        if (e.target.matches('[data-cond]')) { l.condition = e.target.value; l.charge = l.charges[l.condition] || 0; render(); }
        if (e.target.matches('[data-charge]')) { l.charge = Math.max(0, parseFloat(e.target.value) || 0); render(); }
    });
    document.addEventListener('click', (e) => {
        const r = e.target.closest('[data-remove]'); if (r) { items.delete(Number(r.closest('tr').dataset.id)); render(); }
        const s = e.target.closest('[data-scan]'); if (s) { e.preventDefault(); $('scan').value = s.dataset.scan; find(); }
    });
    $('scan-btn').onclick = find;
    $('scan').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); find(); } });
    $('return-form').addEventListener('submit', () => { $('submit').disabled = true; $('submit').textContent = 'Saving…'; });
    if ($('scan').value) find();
})();
</script>
@endpush
