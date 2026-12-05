@extends('layouts.app')
@section('title', 'Settings')
@section('content')
<div class="page-head"><div><h1>Library configuration</h1><div class="sub">Changes apply to new transactions. Membership types can override loan periods, limits and fine rates.</div></div></div>
<form method="post">@csrf @method('put')
<div class="grid grid-2">
@foreach($groups as $group => $items)
    <div class="card">
        <h2>{{ $group }}</h2>
        <div class="form-grid">
        @foreach($items as $s)
            @php $name = 's['.$s['key'].']'; @endphp
            @if($s['type'] === 'bool')
                <x-field class="full" :name="$name" type="checkbox" :label="$s['label']" :value="$s['value']" :help="$s['help'] ?? null" />
            @elseif($s['type'] === 'text')
                <x-field class="full" :name="$name" type="textarea" :label="$s['label']" :value="$s['value']" :help="$s['help'] ?? null" />
            @elseif($s['key'] === 'receipt_width')
                <x-field :name="$name" :label="$s['label']" :options="['thermal' => 'Thermal (80 mm)', 'a4' => 'A4 / Letter']" :value="$s['value']" :empty="false" />
            @else
                <x-field :name="$name" :type="in_array($s['type'], ['int','decimal']) ? 'number' : 'text'" :label="$s['label']" :value="$s['value']" :help="$s['help'] ?? null"
                    :step="$s['type'] === 'decimal' ? '0.01' : '1'" min="0" />
            @endif
        @endforeach
        </div>
    </div>
@endforeach
</div>
<button class="btn primary lg" type="submit">Save settings</button>
</form>
@endsection
