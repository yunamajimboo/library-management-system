@extends('layouts.app')
@section('title', 'Members')
@section('content')
<div class="page-head">
    <div><h1>Library members</h1><div class="sub">Search, filter and manage member accounts.</div></div>
    <div class="actions">
        <a class="btn" href="{{ route('members.export', request()->query() + ['format' => 'xlsx']) }}">Excel</a>
        <a class="btn" href="{{ route('members.export', request()->query() + ['format' => 'csv']) }}">CSV</a>
        @can('members.create')<a class="btn primary" href="{{ route('members.create') }}">+ Register member</a>@endcan
    </div>
</div>
<div class="card flush">
    <form class="filters" method="get" style="padding:1rem 1.2rem 0">
        <div class="f grow"><label>Search</label><input type="search" name="q" value="{{ request('q') }}" placeholder="Name, member ID, e-mail, phone, ID number"></div>
        <div class="f"><label>Type</label><select name="type"><option value="">All</option>@foreach($types as $id => $n)<option value="{{ $id }}" @selected(request('type')==$id)>{{ $n }}</option>@endforeach</select></div>
        <div class="f"><label>Account status</label><select name="status"><option value="">All</option>@foreach(['active'=>'Active','expired'=>'Expired','suspended'=>'Suspended','inactive'=>'Deactivated'] as $k=>$v)<option value="{{ $k }}" @selected(request('status')==$k)>{{ $v }}</option>@endforeach</select></div>
        <div class="f"><label>&nbsp;</label><label class="check"><input type="checkbox" name="overdue" value="1" @checked(request('overdue'))> Has overdue</label></div>
        <div class="f"><label>&nbsp;</label><label class="check"><input type="checkbox" name="owing" value="1" @checked(request('owing'))> Owes fines</label></div>
        <div class="f"><button class="btn primary">Filter</button> <a class="btn ghost" href="{{ route('members.index') }}">Reset</a></div>
    </form>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>{!! sort_link('code', 'Member ID') !!}</th><th>{!! sort_link('name', 'Name') !!}</th><th>Type</th><th>Contact</th><th>{!! sort_link('expires', 'Expires') !!}</th><th>Status</th><th class="num">{!! sort_link('loans', 'On loan') !!}</th><th class="num">Overdue</th><th class="num">{!! sort_link('balance', 'Unpaid') !!}</th></tr></thead>
        <tbody>
        @forelse($members as $m)
            <tr>
                <td class="mono"><a href="{{ route('members.show', $m) }}">{{ $m->member_code }}</a></td>
                <td><a href="{{ route('members.show', $m) }}"><strong>{{ $m->last_name }}, {{ $m->first_name }}</strong></a>@if($m->id_number)<br><small>{{ $m->id_number }}</small>@endif</td>
                <td>{{ $m->membershipType->name }}</td>
                <td><small>{{ $m->email }}<br>{{ $m->phone }}</small></td>
                <td>{{ $m->expires_at->format('M d, Y') }}</td>
                <td><x-status :value="$m->account_status"/></td>
                <td class="num">{{ $m->loans_count }}</td>
                <td class="num">@if($m->overdue_count)<span class="badge overdue">{{ $m->overdue_count }}</span>@else 0 @endif</td>
                <td class="num">{{ $m->balance > 0 ? money($m->balance) : '—' }}</td>
            </tr>
        @empty <tr><td colspan="9" class="empty">No members found.</td></tr> @endforelse
        </tbody></table></div>
    {{ $members->links() }}
</div>
@endsection
