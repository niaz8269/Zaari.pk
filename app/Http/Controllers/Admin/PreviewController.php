<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Post;

/** Staff-only preview of a page or journal post in any state (draft, scheduled, archived), exactly as visitors will see it. */
class PreviewController extends Controller
{
    public function show(string $type, int $id)
    {
        if ($type === 'page') {
            $response = response()->view('pages.show', ['page' => Page::findOrFail($id), 'preview' => true]);
        } elseif ($type === 'post') {
            $response = response()->view('pages.post', ['post' => Post::findOrFail($id), 'preview' => true]);
        } else {
            abort(404);
        }

        return $response->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store, private');
    }
}
