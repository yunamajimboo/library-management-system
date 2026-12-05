<details class="mt-1"><summary><small>View as table</small></summary>
    <table class="table compact"><thead><tr><th></th>@foreach($series as $name => $v)<th class="num">{{ $name }}</th>@endforeach</tr></thead><tbody>
        @foreach($labels as $i => $label)<tr><td>{{ $label }}</td>@foreach($series as $values)<td class="num">{{ number_format($values[$i] ?? 0) }}</td>@endforeach</tr>@endforeach
    </tbody></table>
</details>
