<?php

namespace App\Http\Controllers\Config;

use App\Http\Controllers\Controller;
use App\Models\Author;
use App\Models\Category;
use App\Models\Publisher;
use App\Models\Shelf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Simple reference tables: categories, shelves/locations, authors, publishers. */
class LookupController extends Controller
{
    protected function meta(string $lookup): array
    {
        return match ($lookup) {
            'categories' => ['model' => Category::class, 'title' => 'Book categories', 'count' => 'books', 'fields' => [
                'name' => ['label' => 'Name', 'rules' => 'required|string|max:100', 'unique' => true],
                'code' => ['label' => 'Code', 'rules' => 'nullable|string|max:20', 'unique' => true],
                'description' => ['label' => 'Description', 'rules' => 'nullable|string|max:255'],
                'is_active' => ['label' => 'Active', 'rules' => 'boolean', 'type' => 'checkbox']]],
            'shelves' => ['model' => Shelf::class, 'title' => 'Locations, shelves and racks', 'count' => 'copies', 'fields' => [
                'location' => ['label' => 'Location / section', 'rules' => 'required|string|max:100'],
                'shelf_number' => ['label' => 'Shelf no.', 'rules' => 'required|string|max:20'],
                'rack_number' => ['label' => 'Rack no.', 'rules' => 'required|string|max:20'],
                'description' => ['label' => 'Description', 'rules' => 'nullable|string|max:255'],
                'is_active' => ['label' => 'Active', 'rules' => 'boolean', 'type' => 'checkbox']]],
            'authors' => ['model' => Author::class, 'title' => 'Authors', 'count' => 'books', 'fields' => [
                'name' => ['label' => 'Name', 'rules' => 'required|string|max:150', 'unique' => true],
                'bio' => ['label' => 'Notes', 'rules' => 'nullable|string|max:2000']]],
            'publishers' => ['model' => Publisher::class, 'title' => 'Publishers', 'count' => 'books', 'fields' => [
                'name' => ['label' => 'Name', 'rules' => 'required|string|max:150', 'unique' => true],
                'address' => ['label' => 'Address', 'rules' => 'nullable|string|max:255'],
                'contact' => ['label' => 'Contact', 'rules' => 'nullable|string|max:255']]],
        };
    }

    public function index(Request $request, string $lookup)
    {
        $meta = $this->meta($lookup);
        $q = $meta['model']::query()->withCount($meta['count']);
        if ($term = $request->q) {
            $first = array_key_first($meta['fields']);
            $q->where($first, 'like', "%{$term}%");
        }
        $q->orderBy(array_key_first($meta['fields']));
        if ($lookup === 'shelves') {
            $q->orderBy('shelf_number')->orderBy('rack_number');
        }

        return view('config.lookups', ['lookup' => $lookup, 'meta' => $meta, 'items' => $q->paginate(50)->withQueryString(),
            'edit' => $request->filled('edit') ? $meta['model']::find($request->edit) : null]);
    }

    protected function rules(string $lookup, ?int $id): array
    {
        $meta = $this->meta($lookup);
        $table = (new $meta['model'])->getTable();
        $rules = [];
        foreach ($meta['fields'] as $f => $def) {
            $rules[$f] = explode('|', $def['rules']);
            if (! empty($def['unique'])) {
                $rules[$f][] = Rule::unique($table, $f)->ignore($id);
            }
        }
        if ($lookup === 'shelves') {
            $rules['rack_number'][] = Rule::unique('shelves')->where(fn ($q) => $q->where('location', request('location'))
                ->where('shelf_number', request('shelf_number')))->ignore($id);
        }

        return $rules;
    }

    public function store(Request $request, string $lookup)
    {
        $data = $request->validate($this->rules($lookup, null));
        $this->meta($lookup)['model']::create($data);

        return back()->with('success', 'Saved.');
    }

    public function update(Request $request, string $lookup, int $id)
    {
        $item = $this->meta($lookup)['model']::findOrFail($id);
        $item->update($request->validate($this->rules($lookup, $id)));

        return redirect()->route('config.lookups', $lookup)->with('success', 'Updated.');
    }
}
