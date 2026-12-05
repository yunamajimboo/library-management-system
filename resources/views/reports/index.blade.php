@extends('layouts.app')
@section('title', 'Reports')
@section('content')
<div class="page-head"><div><h1>Reports and analytics</h1><div class="sub">Every report supports date filters, search, sorting, grouping with subtotals, printing, Excel / CSV / PDF export and drill-down.</div></div></div>
<div class="grid grid-2">
@foreach($reports as $group => $items)
    <div class="card">
        <h2>{{ \App\Reports\ReportCatalog::GROUPS[$group] }}</h2>
        <ul class="list-plain">
            @foreach($items as $key => $r)
                <li><a href="{{ route('reports.show', $key) }}"><strong>{{ $r['title'] }}</strong></a><br><small>{{ $r['desc'] }}</small></li>
            @endforeach
        </ul>
    </div>
@endforeach
</div>
@endsection
