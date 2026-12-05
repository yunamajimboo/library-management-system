@if (session('success'))
    <div class="flash success">{{ session('success') }} @if(session('print'))<a class="btn sm" style="margin-left:.6rem" target="_blank" href="{{ session('print') }}">🖨 Print receipt</a>@endif</div>
@endif
@if (session('error'))
    <div class="flash error">
        <strong>{{ session('error') }}</strong>
        @if (session('rule_errors'))
            <ul>@foreach (session('rule_errors') as $msg)<li>{{ $msg }}</li>@endforeach</ul>
        @endif
    </div>
@endif
@if (session('warning'))
    <div class="flash warning">{{ session('warning') }}</div>
@endif
@if ($errors->any())
    <div class="flash error"><strong>Please correct the highlighted fields.</strong>
        <ul>@foreach ($errors->all() as $msg)<li>{{ $msg }}</li>@endforeach</ul>
    </div>
@endif
