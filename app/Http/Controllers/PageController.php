<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Collection;
use App\Models\Faq;
use App\Models\NewsletterSubscriber;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\SizeGuide;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PageController extends Controller
{
    public function show(string $slug)
    {
        $page = Page::where('slug', $slug)->where('is_published', true)->firstOrFail();

        return view('pages.show', compact('page'));
    }

    public function faqs()
    {
        $faqs = Faq::where('is_active', true)->orderBy('position')->get()->groupBy('group');

        return view('pages.faqs', compact('faqs'));
    }

    public function sizeGuide()
    {
        return view('pages.size-guide', ['guides' => SizeGuide::orderBy('name')->get()]);
    }

    public function journal()
    {
        $posts = Post::whereNotNull('published_at')->where('published_at', '<=', now())->latest('published_at')->paginate(9);

        return view('pages.journal', compact('posts'));
    }

    public function post(string $slug)
    {
        $post = Post::where('slug', $slug)->whereNotNull('published_at')->where('published_at', '<=', now())->firstOrFail();

        return view('pages.post', compact('post'));
    }

    public function subscribe(Request $request)
    {
        $data = $request->validate(['email' => 'required|email:rfc|max:190', 'consent' => 'accepted', 'source' => 'nullable|string|max:30']);
        $sub = NewsletterSubscriber::firstOrNew(['email' => strtolower($data['email'])]);
        $sub->fill(['source' => $data['source'] ?? 'site', 'email_consent' => true, 'unsubscribed_at' => null]);
        $sub->token ??= Str::random(32);
        $sub->save();

        if ($request->expectsJson()) return response()->json(['message' => 'Thank you for subscribing.']);

        return back()->with('status', 'Thank you for subscribing.');
    }

    public function unsubscribe(string $token)
    {
        $sub = NewsletterSubscriber::where('token', $token)->firstOrFail();
        $sub->update(['unsubscribed_at' => now(), 'email_consent' => false, 'whatsapp_consent' => false]);

        return view('pages.unsubscribed');
    }

    public function sitemap()
    {
        $urls = collect([route('home'), route('shop'), route('collections.index'), route('size-guide'), route('faqs'), route('journal')]);
        $urls = $urls->merge(Category::where('is_active', true)->pluck('slug')->map(fn ($s) => route('category.show', $s)))
            ->merge(Collection::where('is_active', true)->pluck('slug')->map(fn ($s) => route('collections.show', $s)))
            ->merge(Page::where('is_published', true)->pluck('slug')->map(fn ($s) => route('page.show', $s)))
            ->merge(Post::whereNotNull('published_at')->pluck('slug')->map(fn ($s) => route('journal.show', $s)));
        $products = Product::active()->get(['slug', 'updated_at']);

        return response()->view('pages.sitemap', compact('urls', 'products'))->header('Content-Type', 'application/xml');
    }

    public function robots()
    {
        $body = "User-agent: *\nDisallow: /admin\nDisallow: /cart\nDisallow: /checkout\nDisallow: /account\nDisallow: /order/\nDisallow: /track/\nDisallow: /search\n\nSitemap: ".url('/sitemap.xml')."\n";

        return response($body, 200, ['Content-Type' => 'text/plain']);
    }

    /** Branded SVG placeholder used until real product photography is uploaded. */
    public function placeholder(string $hex)
    {
        abort_unless(preg_match('/^[0-9a-fA-F]{6}$/', $hex), 404);
        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 800"><rect width="800" height="800" fill="#FFFFFF"/><rect width="800" height="800" fill="#F5F2E9"/>
<g transform="translate(140,300)"><path d="M0 220 L40 40 Q60 10 100 30 L180 70 Q230 90 300 100 L460 140 Q520 160 520 200 L520 220 Z" fill="#{$hex}" stroke="#171717" stroke-opacity=".25" stroke-width="3"/><rect x="-6" y="214" width="532" height="26" rx="6" fill="#171717" fill-opacity=".85"/></g>
<text x="400" y="640" text-anchor="middle" font-family="Georgia,serif" font-size="30" letter-spacing="10" fill="#7A5A18" fill-opacity=".8">ZAARI</text></svg>
SVG;

        return response($svg, 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=604800']);
    }
}
