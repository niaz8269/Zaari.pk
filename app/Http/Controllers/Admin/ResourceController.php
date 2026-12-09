<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Admin;
use App\Support\Media;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Generic CRUD driven by config/admin_resources.php */
class ResourceController extends Controller
{
    protected function cfg(string $key): array
    {
        $cfg = config('admin_resources.'.$key);
        abort_unless($cfg, 404);
        abort_unless(auth()->user()->allows($cfg['permission']), 403, 'You do not have permission for this area.');

        return $cfg + ['key' => $key];
    }

    protected function options(string|array $src): array
    {
        if (is_array($src)) return $src;

        return match ($src) {
            'categories' => \App\Models\Category::orderBy('name')->get()->mapWithKeys(fn ($c) => [$c->id => ($c->parent_id ? '— ' : '').$c->name])->all(),
            'post_categories' => \App\Models\PostCategory::orderBy('position')->orderBy('name')->pluck('name', 'id')->all(),
            'size_guides' => \App\Models\SizeGuide::orderBy('name')->pluck('name', 'id')->all(),
            'option_types' => \App\Models\OptionType::orderBy('position')->pluck('name', 'id')->all(),
            'provinces' => collect(array_keys(config('zaari.provinces')))->mapWithKeys(fn ($p) => [$p => $p])->all(),
            'menu_parents' => \App\Models\MenuItem::whereNull('parent_id')->orderBy('location')->orderBy('position')->get()->mapWithKeys(fn ($m) => [$m->id => "[{$m->location}] {$m->label}"])->all(),
            default => [],
        };
    }

    public function index(Request $request, string $key)
    {
        $cfg = $this->cfg($key);
        $q = $cfg['model']::query()->with($cfg['with'] ?? []);
        if (($s = trim((string) $request->query('q'))) !== '' && ! empty($cfg['search'])) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%';
            $q->where(function ($w) use ($cfg, $like) {
                foreach ($cfg['search'] as $f) $w->orWhere($f, 'like', $like);
            });
        }
        foreach ($cfg['order'] as $i => $col) {
            $q->orderBy($col, ($cfg['order_dir'] ?? 'asc'));
        }
        $rows = $q->paginate(25)->withQueryString();

        return view('admin.resource.index', compact('cfg', 'rows'));
    }

    public function create(string $key)
    {
        $cfg = $this->cfg($key);

        return view('admin.resource.form', ['cfg' => $cfg, 'row' => null, 'options' => $this->allOptions($cfg)]);
    }

    public function edit(string $key, int $id)
    {
        $cfg = $this->cfg($key);
        $row = $cfg['model']::findOrFail($id);

        return view('admin.resource.form', ['cfg' => $cfg, 'row' => $row, 'options' => $this->allOptions($cfg)]);
    }

    protected function allOptions(array $cfg): array
    {
        $o = [];
        foreach ($cfg['fields'] as $name => $f) {
            if (! empty($f['options'])) $o[$name] = $this->options($f['options']);
        }

        return $o;
    }

    public function store(Request $request, string $key)
    {
        $cfg = $this->cfg($key);
        $data = $this->prepare($request, $cfg);
        $row = $cfg['model']::create($data);
        Admin::log('created', $row, $cfg['singular'].': '.($row->name ?? $row->title ?? $row->label ?? $row->code ?? $row->question ?? $row->key ?? $row->id));
        $this->flush();

        return redirect()->route('admin.resource.index', $key)->with('status', $cfg['singular'].' created.');
    }

    public function update(Request $request, string $key, int $id)
    {
        $cfg = $this->cfg($key);
        $row = $cfg['model']::findOrFail($id);
        $data = $this->prepare($request, $cfg, $row);
        $row->update($data);
        Admin::log('updated', $row, $cfg['singular'].' #'.$row->id);
        $this->flush();

        return redirect()->route('admin.resource.index', $key)->with('status', $cfg['singular'].' updated.');
    }

    /** Copy an item as a hidden draft (images are copied too, so deleting one never breaks the other). */
    public function duplicate(string $key, int $id)
    {
        $cfg = $this->cfg($key);
        abort_unless(! empty($cfg['duplicate']), 404);
        $row = $cfg['model']::findOrFail($id);
        $copy = $row->replicate();
        foreach (['title', 'name', 'question', 'label'] as $f) {
            if (array_key_exists($f, $cfg['fields']) && $row->{$f}) { $copy->{$f} = Str::limit($row->{$f}, 140, '').' (copy)'; break; }
        }
        if (array_key_exists('slug', $cfg['fields'])) {
            $base = ($row->slug ?: 'item').'-copy';
            $slug = $base;
            for ($i = 2; $cfg['model']::query()->where('slug', $slug)->exists(); $i++) $slug = $base.'-'.$i;
            $copy->slug = $slug;
        }
        foreach ($cfg['fields'] as $name => $f) {
            if ($f['type'] === 'image' && $row->{$name} && ! str_starts_with($row->{$name}, 'brand/') && Storage::disk('public')->exists($row->{$name})) {
                $new = trim($f['dir'] ?? 'uploads', '/').'/'.Str::random(40).'.'.pathinfo($row->{$name}, PATHINFO_EXTENSION);
                Storage::disk('public')->copy($row->{$name}, $new);
                $copy->{$name} = $new;
            }
        }
        // a copy never goes live by itself
        if (array_key_exists('status', $cfg['fields'])) $copy->status = 'draft';
        if (array_key_exists('is_active', $cfg['fields'])) $copy->is_active = false;
        if ($key === 'posts') $copy->published_at = null;
        if ($key === 'pages') $copy->publish_at = null;
        $copy->save();
        Admin::log('duplicated', $copy, $cfg['singular'].' #'.$row->id.' copied to #'.$copy->id);
        $this->flush();

        return redirect()->route('admin.resource.edit', [$key, $copy->id])->with('status', 'Copy created as a hidden draft. Review it, then publish.');
    }

    /** Save a drag-and-drop order. Only the rows sent are re-sequenced, using the positions they already held. */
    public function reorder(Request $request, string $key)
    {
        $cfg = $this->cfg($key);
        abort_unless(! empty($cfg['sortable']), 404);
        $ids = collect($request->validate(['ids' => ['required', 'array', 'min:2', 'max:200'], 'ids.*' => ['integer', 'distinct']])['ids'])->map(fn ($i) => (int) $i);
        $rows = $cfg['model']::whereIn('id', $ids)->get()->keyBy('id');
        abort_unless($rows->count() === $ids->count(), 422, 'Unknown item in the list.');
        $base = max(0, (int) $rows->min('position'));
        foreach ($ids as $i => $id) {
            $rows[$id]->forceFill(['position' => $base + $i])->save();
        }
        Admin::log('reordered', null, $cfg['title'].': '.$ids->implode(','));
        $this->flush();

        return response()->json(['ok' => true]);
    }

    public function destroy(string $key, int $id)
    {
        $cfg = $this->cfg($key);
        $row = $cfg['model']::findOrFail($id);
        try {
            $row->delete();
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->withErrors(['delete' => 'This '.strtolower($cfg['singular']).' is in use and cannot be deleted.']);
        }
        Admin::log('deleted', null, $cfg['singular'].' #'.$id);
        $this->flush();

        return redirect()->route('admin.resource.index', $key)->with('status', $cfg['singular'].' deleted.');
    }

    protected function prepare(Request $request, array $cfg, $row = null): array
    {
        $rules = [];
        foreach ($cfg['fields'] as $name => $f) {
            $rule = $f['rules'] ?? 'nullable';
            $rules[$name] = str_replace('{id}', (string) ($row->id ?? 'NULL'), $rule);
            if (in_array($f['type'], ['multiselect', 'list', 'grid'], true) && ! str_contains($rule, 'array') && $f['type'] === 'multiselect') {
                $rules[$name] = 'nullable|array';
            }
        }
        $data = $request->validate($rules);
        $out = [];
        foreach ($cfg['fields'] as $name => $f) {
            if (! empty($f['keep_if_missing']) && ! $request->has($name)) continue;   // older forms that never send it leave it unchanged
            $val = $data[$name] ?? null;
            switch ($f['type']) {
                case 'checkbox': $out[$name] = $request->boolean($name); break;
                case 'number': $out[$name] = ($val === null || $val === '') ? ($f['default'] ?? null) : (int) $val; break;
                case 'datetime': $out[$name] = ($val === null || $val === '') ? null : \Illuminate\Support\Carbon::parse($val); break;
                case 'select': $out[$name] = ($val === '' ? null : $val); break;
                case 'multiselect': $out[$name] = array_values(array_map(fn ($v) => is_numeric($v) ? (int) $v : $v, (array) ($request->input($name, [])))); break;
                case 'list':
                    $out[$name] = array_values(array_filter(array_map('trim', explode(',', (string) $val)), fn ($x) => $x !== ''));
                    break;
                case 'grid':
                    $lines = array_filter(array_map('trim', preg_split('/\r?\n/', (string) $val)), fn ($x) => $x !== '');
                    $out[$name] = array_values(array_map(fn ($l) => array_map('trim', explode(',', $l)), $lines));
                    break;
                case 'json':
                    $out[$name] = ($val === null || trim((string) $val) === '') ? null : json_decode($val, true);
                    abort_if($out[$name] === null && trim((string) $val) !== '' && json_last_error() !== JSON_ERROR_NONE, 422, 'Invalid JSON in '.$f['label']);
                    break;
                case 'image':
                    if ($request->boolean($name.'_remove')) {
                        if ($row && $row->{$name} && ! str_starts_with($row->{$name}, 'brand/')) Storage::disk('public')->delete($row->{$name});
                        $out[$name] = null;
                    }
                    if ($request->hasFile($name)) {
                        if ($row && $row->{$name} && ! str_starts_with($row->{$name}, 'brand/')) Storage::disk('public')->delete($row->{$name});
                        $out[$name] = Media::storeImage($request->file($name), $f['dir'] ?? 'uploads');
                    }
                    break;
                default:
                    $out[$name] = ($val === '' ? null : $val);
                    if ($name === 'content' && is_string($out[$name])) $out[$name] = \App\Support\Html::clean($out[$name]); // staff HTML is stored sanitised
            }
            if ($name === 'slug' || (($cfg['slug_from'] ?? null) && $name === $cfg['slug_from'])) {
                // handled below
            }
        }
        if (array_key_exists('slug', $cfg['fields']) && empty($out['slug'])) {
            // "auto if empty": build it from the name/title, and make it unique (per option type for option values)
            $src = $cfg['slug_from'] ?? collect(['name', 'title', 'value', 'question'])->first(fn ($k) => ! empty($out[$k]));
            $base = Str::slug((string) ($out[$src] ?? '')) ?: 'item-'.Str::lower(Str::random(6));
            $slug = $base;
            for ($i = 2; $cfg['model']::query()
                ->where('slug', $slug)
                ->when(isset($out['option_type_id']), fn ($q) => $q->where('option_type_id', $out['option_type_id']))
                ->when($row, fn ($q) => $q->whereKeyNot($row->getKey()))
                ->exists(); $i++) {
                $slug = $base.'-'.$i;
            }
            $out['slug'] = $slug;
        }
        if (array_key_exists('code', $cfg['fields']) && ! empty($cfg['fields']['code']['upper']) && ! empty($out['code'])) {
            $out['code'] = strtoupper($out['code']);
        }

        return $out;
    }

    protected function flush(): void
    {
        foreach (['home.cats', 'menus', 'popular_searches'] as $k) \Illuminate\Support\Facades\Cache::forget($k);
        \App\Models\Setting::flush();
    }
}
