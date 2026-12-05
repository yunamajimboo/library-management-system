@extends('layouts.app')
@section('title', 'Check-out')
@section('content')
<div class="page-head"><div><h1>Book check-out</h1><div class="sub">Scan or type the member ID, then scan each book. All books are saved in one transaction.</div></div></div>
<form method="post" action="{{ route('checkout') }}" id="checkout-form" data-no-lock>
@csrf
<input type="hidden" name="member_id" id="member_id" value="{{ old('member_id') }}">
<div class="grid grid-2">
    <div class="card">
        <h2>1 · Member</h2>
        <div class="scan"><input type="text" id="member-q" placeholder="Member ID, name, e-mail…" value="{{ $prefill }}" autocomplete="off" autofocus>
            <button class="btn" type="button" id="member-find">Find</button></div>
        <div id="member-results" class="mt-1"></div>
        <div id="member-box" class="mt-2 hidden"></div>
    </div>
    <div class="card">
        <h2>2 · Books</h2>
        <div class="scan"><input type="text" id="copy-q" placeholder="Scan barcode / accession number" autocomplete="off" disabled>
            <button class="btn" type="button" id="copy-add" disabled>Add</button></div>
        <div id="copy-msg" class="mt-1"></div>
        <div class="table-wrap mt-1"><table class="table compact"><thead><tr><th>Barcode</th><th>Title</th><th>Location</th><th></th></tr></thead>
            <tbody id="cart"><tr class="empty-row"><td colspan="4" class="empty">No books scanned yet.</td></tr></tbody></table></div>
        <div class="mt-1"><input type="text" name="notes" placeholder="Notes (optional)" maxlength="255"></div>
        <div class="mt-2" style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap">
            <div id="due-info" class="muted"></div>
            <button class="btn primary lg" type="submit" id="submit" disabled>Complete check-out</button>
        </div>
    </div>
</div>
</form>
@endsection
@push('scripts')
<script>
(() => {
    const $ = (id) => document.getElementById(id);
    let member = null; const cart = new Map();
    const lookupMember = async (q, id) => {
        if (!q) return;
        $('member-results').innerHTML = '<small class="muted">Searching…</small>';
        try {
            const d = await lms.get(@json(route('lookup.member')) + '?q=' + encodeURIComponent(q) + (id ? '&id=' + id : ''));
            if (d.member) { $('member-results').innerHTML = ''; return showMember(d.member); }
            if (!d.members.length) { $('member-results').innerHTML = '<div class="flash error">No member found.</div>'; return; }
            $('member-results').innerHTML = '<ul class="list-plain">' + d.members.map(m =>
                `<li><a href="#" data-pick="${m.id}" data-code="${lms.esc(m.code)}"><strong>${lms.esc(m.name)}</strong></a> <span class="mono">${lms.esc(m.code)}</span> · ${lms.esc(m.type)} <span class="badge ${m.status}">${m.status}</span></li>`).join('') + '</ul>';
        } catch (e) { $('member-results').innerHTML = `<div class="flash error">${lms.esc(e.message)}</div>`; }
    };
    const showMember = (m) => {
        member = m; $('member_id').value = m.id; $('member-q').value = m.code;
        const ok = m.problems.length === 0;
        $('member-box').classList.remove('hidden');
        $('member-box').innerHTML = `
            <div class="member-card"><div class="avatar-lg">${lms.esc(m.name.split(' ').map(p => p[0]).join('').slice(0,2).toUpperCase())}</div>
            <div><a href="${m.url}" target="_blank"><strong style="font-size:1.1rem">${lms.esc(m.name)}</strong></a><br>
            <span class="mono">${lms.esc(m.code)}</span> · ${lms.esc(m.type)} · <span class="badge ${m.status}">${m.status}</span> · expires ${lms.esc(m.expires)}</div></div>
            <div class="stat-row"><div>On loan<b>${m.on_loan} / ${m.max}</b></div><div>Overdue<b>${m.overdue}</b></div><div>Unpaid<b>${lms.money(m.balance)}</b></div><div>Loan period<b>${m.loan_days} days</b></div></div>
            ${ok ? '<div class="flash success mt-1">Eligible to borrow.</div>' : '<div class="flash error mt-1"><strong>Borrowing blocked</strong><ul>' + m.problems.map(p => `<li>${lms.esc(p)}</li>`).join('') + '</ul></div>'}
            ${m.ready.length ? '<div class="flash info">Reserved books ready for pickup: ' + m.ready.map(r => `<a href="#" data-scan="${lms.esc(r.barcode)}">${lms.esc(r.title)} (${lms.esc(r.barcode)})</a>`).join(', ') + '</div>' : ''}
            ${m.loans.length ? '<details><summary>Current loans (' + m.loans.length + ')</summary><ul>' + m.loans.map(l => `<li>${lms.esc(l.title)} <span class="mono">${lms.esc(l.acc)}</span> – due ${lms.esc(l.due)} ${l.overdue ? '<span class="badge overdue">overdue</span>' : ''}</li>`).join('') + '</ul></details>' : ''}`;
        $('copy-q').disabled = $('copy-add').disabled = !ok;
        $('due-info').textContent = ok ? 'Due date: ' + m.due_date : '';
        if (ok) $('copy-q').focus();
        render();
    };
    const addCopy = async () => {
        const code = $('copy-q').value.trim(); if (!code || !member) return;
        $('copy-q').value = '';
        if ([...cart.values()].some(c => c.barcode === code || c.accession === code)) { $('copy-msg').innerHTML = '<div class="flash warning">Already in the list.</div>'; return; }
        if (cart.size + member.on_loan >= member.max) { $('copy-msg').innerHTML = `<div class="flash error">Borrowing limit of ${member.max} reached.</div>`; return; }
        try {
            const d = await lms.get(@json(route('lookup.copy')) + '?barcode=' + encodeURIComponent(code) + '&member_id=' + member.id);
            cart.set(d.copy.id, d.copy); $('copy-msg').innerHTML = ''; render();
        } catch (e) { $('copy-msg').innerHTML = `<div class="flash error">${lms.esc(e.message)}</div>`; }
        $('copy-q').focus();
    };
    const render = () => {
        const rows = [...cart.values()].map(c => `<tr><td class="mono">${lms.esc(c.barcode)}<input type="hidden" name="barcodes[]" value="${lms.esc(c.barcode)}"></td>
            <td><strong>${lms.esc(c.title)}</strong><br><small>${lms.esc(c.authors)}</small></td><td><small>${lms.esc(c.location || '')}</small></td>
            <td><button type="button" class="btn sm ghost" data-remove="${c.id}">✕</button></td></tr>`);
        $('cart').innerHTML = rows.length ? rows.join('') : '<tr><td colspan="4" class="empty">No books scanned yet.</td></tr>';
        $('submit').disabled = !member || member.problems.length > 0 || cart.size === 0;
        $('submit').textContent = cart.size ? `Complete check-out (${cart.size})` : 'Complete check-out';
    };
    $('member-find').onclick = () => lookupMember($('member-q').value.trim());
    $('member-q').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); lookupMember(e.target.value.trim()); } });
    $('copy-add').onclick = addCopy;
    $('copy-q').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); addCopy(); } });
    document.addEventListener('click', (e) => {
        const p = e.target.closest('[data-pick]'); if (p) { e.preventDefault(); lookupMember(p.dataset.code, p.dataset.pick); }
        const r = e.target.closest('[data-remove]'); if (r) { cart.delete(Number(r.dataset.remove)); render(); }
        const s = e.target.closest('[data-scan]'); if (s) { e.preventDefault(); $('copy-q').value = s.dataset.scan; addCopy(); }
    });
    $('checkout-form').addEventListener('submit', () => { $('submit').disabled = true; $('submit').textContent = 'Saving…'; });
    if ($('member-q').value) lookupMember($('member-q').value.trim());
})();
</script>
@endpush
