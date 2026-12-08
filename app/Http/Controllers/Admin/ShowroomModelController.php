<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ShowroomModel;
use App\Services\GlbInspector;
use App\Services\ShowroomService;
use App\Support\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ShowroomModelController extends Controller
{
    public function index()
    {
        return view('admin.showroom.models', ['models' => ShowroomModel::with('product')->latest('id')->get(), 'products' => Product::query()->active()->orderBy('name')->limit(500)->get(['id', 'name', 'sku']),
            'maxMb' => (int) config('showroom.model_max_mb'), 'maxTriangles' => (int) config('showroom.model_max_triangles')]);
    }

    public function store(Request $request, GlbInspector $inspector)
    {
        $request->validate(['product_id' => ['required', 'integer', 'exists:products,id'], 'model' => ['required', 'file']]);
        $file = $request->file('model');
        if (! $file->isValid()) return back()->withErrors(['model' => 'The upload did not complete. Please try again.']);
        if (strtolower($file->getClientOriginalExtension()) !== 'glb') return back()->withErrors(['model' => 'Only .glb (binary glTF) files are accepted. A .gltf file can point at other files, so export as a single .glb.']);

        try {
            $info = $inspector->inspect($file->getRealPath(), (int) config('showroom.model_max_mb') * 1048576, (int) config('showroom.model_max_triangles'));
        } catch (\DomainException $e) {
            return back()->withErrors(['model' => $e->getMessage()]);
        }

        $product = Product::findOrFail($request->input('product_id'));
        $old = ShowroomModel::where('product_id', $product->id)->first();
        $path = 'showroom/models/'.Str::uuid().'.glb';                                       // a random name; the uploaded name is never used on disk
        Storage::disk('public')->putFileAs('showroom/models', $file, basename($path));
        $data = ['path' => $path, 'original_name' => Str::limit(preg_replace('/[^\w.\- ]+/u', '', $file->getClientOriginalName()), 150, ''), 'size_bytes' => $file->getSize(), 'triangles' => $info['triangles'],
            'checksum' => hash_file('sha256', $file->getRealPath()), 'is_active' => true, 'uploaded_by' => auth()->id()];
        if ($old) { Storage::disk('public')->delete($old->path); $old->update($data); $m = $old; } else { $m = ShowroomModel::create($data + ['product_id' => $product->id]); }
        ShowroomService::forget();
        Admin::log('showroom_model_uploaded', $m, $product->name.': '.number_format($info['triangles']).' triangles, '.round($m->size_bytes / 1048576, 2).' MB');

        return back()->with('status', 'Model uploaded for '.$product->name.' ('.number_format($info['triangles']).' triangles). Visitors can now open it in 3D.');
    }

    public function update(Request $request, ShowroomModel $model)
    {
        $d = $request->validate([
            'hotspots' => ['nullable', 'array', 'max:8'],
            'hotspots.*.label' => ['nullable', 'string', 'max:40'],
            'hotspots.*.x' => ['nullable', 'numeric', 'between:-100,100'], 'hotspots.*.y' => ['nullable', 'numeric', 'between:-100,100'], 'hotspots.*.z' => ['nullable', 'numeric', 'between:-100,100'],
        ]);
        $spots = collect($d['hotspots'] ?? [])->filter(fn ($h) => filled($h['label'] ?? null))->map(fn ($h) => ['label' => trim(strip_tags($h['label'])), 'x' => (float) ($h['x'] ?? 0), 'y' => (float) ($h['y'] ?? 0), 'z' => (float) ($h['z'] ?? 0)])->values()->all();
        $model->update(['hotspots' => $spots, 'is_active' => $request->boolean('is_active')]);
        ShowroomService::forget();
        Admin::log('showroom_model_updated', $model, $model->product?->name.': '.count($spots).' hotspot(s), '.($model->is_active ? 'active' : 'hidden'));

        return back()->with('status', 'Model settings saved.');
    }

    public function destroy(ShowroomModel $model)
    {
        Storage::disk('public')->delete($model->path);
        Admin::log('showroom_model_deleted', $model, $model->product?->name);
        $model->delete();
        ShowroomService::forget();

        return back()->with('status', 'Model deleted. The product keeps its photographs.');
    }
}
