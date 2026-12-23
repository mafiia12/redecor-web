<div class="rd-panel">
    <p class="rd-note">{{ $this->done ? 'النتيجة' : 'اللي هيحصل لو نفذت' }}:
        @foreach (array_count_values(array_column($this->plan ?? [], 'action')) as $action => $n)
            {{ __("admin.import_action.{$action}") }} {{ $n }}{{ $loop->last ? '.' : '، ' }}
        @endforeach
    </p>
    <table class="rd-table">
        <thead><tr><th>المصدر</th><th>المكان</th><th>الإجراء</th><th>ملاحظات</th></tr></thead>
        <tbody>
            @foreach ($this->plan ?? [] as $row)
                <tr>
                    <td dir="auto">{{ $row['name'] }}</td>
                    <td dir="auto">{{ $row['target'] }}</td>
                    <td><span @class(['rd-tag', 'bad' => in_array($row['action'], ['error', 'reject']), 'good' => in_array($row['action'], ['create', 'update'])])>{{ __("admin.import_action.{$row['action']}") }}</span></td>
                    <td>{{ implode(' ', $row['notes']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
