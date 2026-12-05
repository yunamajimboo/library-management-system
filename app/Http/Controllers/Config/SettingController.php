<?php

namespace App\Http\Controllers\Config;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Support\Settings;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function edit()
    {
        $defs = Settings::definitions();
        $values = Settings::all();

        return view('config.settings', ['groups' => collect($defs)->map(fn ($d, $k) => $d + ['key' => $k, 'value' => $values[$k] ?? $d['default']])->groupBy('group')]);
    }

    public function update(Request $request)
    {
        $defs = Settings::definitions();
        $rules = [];
        foreach ($defs as $key => $d) {
            $rules["s.{$key}"] = match ($d['type']) {
                'int' => 'required|integer|min:0|max:3650',
                'decimal' => 'required|numeric|min:0|max:9999999',
                'bool' => 'nullable|boolean',
                'text' => 'nullable|string|max:2000',
                default => 'nullable|string|max:255',
            };
        }
        $rules['s.library_name'] = 'required|string|max:255';
        $rules['s.receipt_width'] = 'required|in:a4,thermal';
        $rules['s.accession_prefix'] = 'required|string|max:10|regex:/^[A-Za-z0-9\-_\/]+$/';
        $rules['s.member_prefix'] = 'required|string|max:10|regex:/^[A-Za-z0-9\-_\/]+$/';
        $rules['s.book_prefix'] = 'required|string|max:10|regex:/^[A-Za-z0-9\-_\/]+$/';
        $data = $request->validate($rules, [], collect($defs)->mapWithKeys(fn ($d, $k) => ["s.{$k}" => $d['label']])->all())['s'] ?? [];

        $i = 0;
        foreach ($defs as $key => $d) {
            $value = $d['type'] === 'bool' ? (! empty($data[$key]) ? '1' : '0') : (string) ($data[$key] ?? '');
            $row = SystemSetting::firstOrNew(['key' => $key]);
            $row->fill(['value' => $value, 'type' => $d['type'], 'group' => $d['group'], 'label' => $d['label'], 'help' => $d['help'] ?? null,
                'sort_order' => $i++, 'updated_by' => $this->userId()]);
            $row->save();
        }
        Settings::flush();

        return back()->with('success', 'Settings saved.');
    }
}
