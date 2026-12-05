@extends('layouts.app')
@section('title', $def['title'])
@section('content')
<div class="report-header">
    <h2 style="margin:0">{{ setting('library_name') }}</h2><div>{{ setting('library_address') }}</div>
    <h1 style="margin-top:.6rem">{{ $def['title'] }}</h1>
    @foreach($meta as $m)<div><small>{{ $m }}</small></div>@endforeach
    @if(setting('report_header'))<p>{{ setting('report_header') }}</p>@endif
</div>
<div class="page-head no-print">
    <div><a href="{{ route('reports.index') }}"><small>← Reports</small></a><h1>{{ $def['title'] }}</h1><div class="sub">{{ $def['desc'] }}</div></div>
    <div class="actions">
        <a class="btn" href="{{ request()->fullUrlWithQuery(['format' => 'xlsx']) }}">Excel</a>
        <a class="btn" href="{{ request()->fullUrlWithQuery(['format' => 'csv']) }}">CSV</a>
        <a class="btn" href="{{ request()->fullUrlWithQuery(['format' => 'pdf']) }}">PDF</a>
        <a class="btn primary" href="{{ request()->fullUrlWithQuery(['print' => 1]) }}" onclick="if (new URLSearchParams(location.search).get('print')) { window.print(); return false; }">🖨 Print</a>
    </div>
</div>
<div class="card flush">
    <form class="filters" method="get" style="padding:1rem 1.2rem 0">
        @if($def['dates'])
            <div class="f"><label>From</label><input type="date" name="from" value="{{ $from->toDateString() }}"></div>
            <div class="f"><label>To</label><input type="date" name="to" value="{{ $to->toDateString() }}"></div>
            <div class="f"><label>Quick range</label><select onchange="if(this.value){const [a,b]=this.value.split('|');this.form.from.value=a;this.form.to.value=b;this.form.submit();}">
                <option value="">—</option>
                <option value="{{ today()->toDateString() }}|{{ today()->toDateString() }}">Today</option>
                <option value="{{ today()->startOfWeek()->toDateString() }}|{{ today()->toDateString() }}">This week</option>
                <option value="{{ today()->startOfMonth()->toDateString() }}|{{ today()->toDateString() }}">This month</option>
                <option value="{{ today()->subMonthNoOverflow()->startOfMonth()->toDateString() }}|{{ today()->subMonthNoOverflow()->endOfMonth()->toDateString() }}">Last month</option>
                <option value="{{ today()->startOfQuarter()->toDateString() }}|{{ today()->toDateString() }}">This quarter</option>
                <option value="{{ today()->startOfYear()->toDateString() }}|{{ today()->toDateString() }}">This year</option>
                <option value="{{ today()->subYear()->startOfYear()->toDateString() }}|{{ today()->subYear()->endOfYear()->toDateString() }}">Last year</option>
                <option value="{{ today()->subMonths(12)->toDateString() }}|{{ today()->toDateString() }}">Last 12 months</option>
            </select></div>
        @endif
        <div class="f grow"><label>Search</label><input type="search" name="q" value="{{ request('q') }}" placeholder="Search in results"></div>
        @if(collect($columns)->has('category') || in_array($report, ['inventory','available','borrowed','damaged','lost','by_author_publisher','valuation','current_loans','overdue','borrowing_history','most_borrowed','least_borrowed','utilization','inventory_movement']))
            <div class="f"><label>Category</label><select name="category"><option value="">All</option>@foreach($categories as $id => $n)<option value="{{ $id }}" @selected(request('category')==$id)>{{ $n }}</option>@endforeach</select></div>
        @endif
        @if(!empty($def['member_filter']))<div class="f"><label>Member ID</label><input type="text" name="member" value="{{ request('member') }}" placeholder="e.g. MEM-000001"></div>@endif
        @if($def['groupable'])
            <div class="f"><label>Group by</label><select name="group"><option value="">No grouping</option>@foreach($def['groupable'] as $g)<option value="{{ $g }}" @selected($group === $g)>{{ $columns[$g]['label'] }}</option>@endforeach</select></div>
        @endif
        <input type="hidden" name="sort" value="{{ request('sort') }}"><input type="hidden" name="dir" value="{{ request('dir') }}">
        <div class="f"><button class="btn primary">Run report</button></div>
    </form>
    <div class="no-print" style="padding:0 1.2rem .6rem"><small class="muted">{{ implode(' · ', array_slice($meta, 0, -1)) }} · {{ number_format($rowCount) }} row(s). Click a row to open the underlying record.</small></div>
    <div class="table-wrap"><table class="table compact">
        <thead><tr>@foreach($columns as $k => $c)<th class="{{ in_array($c['type'] ?? 'text', ['int','money','pct']) ? 'num' : '' }}">{!! sort_link($k, $c['label']) !!}</th>@endforeach</tr></thead>
        <tbody>
        @forelse($page as $row)
            @if(isset($row['_group']))
                <tr class="group-row"><td colspan="{{ count($columns) }}">{{ $row['_group'] }}</td></tr>
            @else
                <tr class="{{ isset($row['_subtotal']) ? 'subtotal' : '' }}">
                    @foreach($columns as $k => $c)
                        <td class="{{ in_array($c['type'] ?? 'text', ['int','money','pct']) ? 'num' : '' }}">
                            @if($loop->first && !empty($row['_url']) && !isset($row['_subtotal']))<a href="{{ $row['_url'] }}">@include('reports._cell', ['v' => $row[$k] ?? null, 'col' => $c])</a>
                            @elseif(isset($row['_subtotal']) && !empty($c['sum']) || !isset($row['_subtotal']) || $loop->first)@include('reports._cell', ['v' => $row[$k] ?? null, 'col' => $c])@endif
                        </td>
                    @endforeach
                </tr>
            @endif
        @empty
            <tr><td colspan="{{ count($columns) }}" class="empty">No data for the selected filters.</td></tr>
        @endforelse
        </tbody>
        @if($totals)
            <tfoot><tr>@foreach($columns as $k => $c)<td class="{{ in_array($c['type'] ?? 'text', ['int','money','pct']) ? 'num' : '' }}">@if($loop->first){{ $totals['_subtotal'] }}@elseif(!empty($c['sum']))@include('reports._cell', ['v' => $totals[$k], 'col' => $c])@endif</td>@endforeach</tr></tfoot>
        @endif
    </table></div>
    @if($page instanceof \Illuminate\Pagination\LengthAwarePaginator){{ $page->links() }}@endif
</div>
<div class="report-header"><small>{{ setting('report_footer') }}</small></div>
@endsection
