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
        $page = Page::live()->where('slug', $slug)->firstOrFail();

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
        $posts = Post::live()->with('category')->latest('published_at')->paginate(9);

        return view('pages.journal', compact('posts'));
    }

    public function journalCategory(string $slug)
    {
        $category = \App\Models\PostCategory::where('slug', $slug)->where('is_active', true)->firstOrFail();
        $posts = Post::live()->where('post_category_id', $category->id)->latest('published_at')->paginate(9);
        abort_if($posts->isEmpty() && (int) request()->query('page', 1) <= 1, 404);

        return view('pages.journal', compact('posts', 'category'));
    }

    public function post(string $slug)
    {
        $post = Post::live()->where('slug', $slug)->firstOrFail();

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

    /**
     * Only pages that should be found: noindex items, sold-out pairs and thin brand pages are left out.
     * Built from the database and cached for ten minutes.
     */
    /** One-click opt-out from the link in a marketing email (the signed link proves it came from us). */
    public function marketingUnsubscribe(\App\Models\User $user)
    {
        $user->forceFill(['marketing_consent' => false])->save();

        return view('pages.unsubscribed');
    }

    public function sitemap()
    {
        $xml = \Illuminate\Support\Facades\Cache::remember('sitemap.xml', 600, function () {
            $entries = collect([route('home'), route('shop'), route('collections.index'), route('size-guide'), route('faqs'), route('journal')])
                ->map(fn ($u) => ['loc' => $u]);
            if (\App\Support\Showroom::enabled()) {
                $entries->push(['loc' => route('virtual-store')]);
            }
            $mod = fn ($m) => $m->updated_at?->toAtomString();
            foreach (Category::where('is_active', true)->where('seo_noindex', false)->get(['slug', 'updated_at']) as $c) $entries->push(['loc' => route('category.show', $c->slug), 'lastmod' => $mod($c)]);
            foreach (Collection::where('is_active', true)->where('seo_noindex', false)->get(['slug', 'updated_at']) as $c) $entries->push(['loc' => route('collections.show', $c->slug), 'lastmod' => $mod($c)]);
            foreach (Page::live()->where('seo_noindex', false)->get(['slug', 'updated_at']) as $p) $entries->push(['loc' => route('page.show', $p->slug), 'lastmod' => $mod($p)]);
            foreach (Post::live()->where('seo_noindex', false)->get(['slug', 'updated_at']) as $p) $entries->push(['loc' => route('journal.show', $p->slug), 'lastmod' => $mod($p)]);
            foreach (\App\Models\PostCategory::where('is_active', true)->whereHas('posts', fn ($q) => $q->live())->get(['slug', 'updated_at']) as $c) $entries->push(['loc' => route('journal.category', $c->slug), 'lastmod' => $mod($c)]);
            foreach (\App\Support\Brands::indexable() as $slug => $b) $entries->push(['loc' => route('brand.show', $slug)]);
            Product::active()->where('seo_noindex', false)->with(['images', 'variants'])->get()->filter(fn ($p) => $p->in_stock)->each(function ($p) use ($entries, $mod) {
                $images = $p->images->take(5)->pluck('path')->filter(fn ($x) => $x && ! str_starts_with($x, 'placeholder:'))->map(fn ($x) => \App\Support\Media::url($x))->values()->all();
                $entries->push(['loc' => route('product.show', $p->slug), 'lastmod' => $mod($p), 'images' => $images]);
            });

            return view('pages.sitemap', ['entries' => $entries])->render();
        });

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    public function robots()
    {
        $body = "User-agent: *\nDisallow: /admin\nDisallow: /cart\nDisallow: /checkout\nDisallow: /account\nDisallow: /order/\nDisallow: /track/\nDisallow: /search\nDisallow: /wishlist\nDisallow: /unsubscribe/\nDisallow: /whatsapp-optout/\n\nSitemap: ".url('/sitemap.xml')."\n";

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
