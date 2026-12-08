<?php

namespace Database\Seeders;

use App\Models\{Banner, Category, Collection, Coupon, Faq, HomepageSection, InventoryMovement, MenuItem, OptionType, OptionValue, Page, Product, ProductImage, ProductVariant, ShippingRate, SizeGuide, User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // ---- Admin (credentials come from env; change immediately in production) ----
        User::updateOrCreate(['email' => env('ADMIN_EMAIL', 'admin@zaari.pk')], [
            'name' => 'ZAARI Admin',
            'password' => env('ADMIN_PASSWORD', 'ChangeMe!2026'),
            'email_verified_at' => now(),
        ])->forceFill(['role' => 'admin', 'is_active' => true])->save();

        // ---- Option types ----
        $size = OptionType::updateOrCreate(['slug' => 'size'], ['name' => 'Size', 'display' => 'button', 'position' => 1]);
        $color = OptionType::updateOrCreate(['slug' => 'color'], ['name' => 'Color', 'display' => 'swatch', 'position' => 2]);
        $material = OptionType::updateOrCreate(['slug' => 'material'], ['name' => 'Material', 'display' => 'select', 'position' => 3]);
        OptionType::updateOrCreate(['slug' => 'fit'], ['name' => 'Fit', 'display' => 'button', 'position' => 4]);

        foreach (range(36, 46) as $i => $s) {
            OptionValue::updateOrCreate(['option_type_id' => $size->id, 'slug' => (string) $s], ['value' => (string) $s, 'position' => $i]);
        }
        foreach (['XS', 'S', 'M', 'L', 'XL'] as $i => $s) {
            OptionValue::updateOrCreate(['option_type_id' => $size->id, 'slug' => strtolower($s)], ['value' => $s, 'position' => 20 + $i]);
        }
        $colors = ['black' => ['Black', '#171717'], 'white' => ['White', '#F5F5F5'], 'tan' => ['Tan', '#B5895A'], 'brown' => ['Brown', '#5A3A24'], 'navy' => ['Navy', '#1F2A44'], 'beige' => ['Beige', '#D9C7A5'], 'gold' => ['Gold', '#A98235']];
        $cv = [];
        foreach (array_values($colors) as $i => [$name, $hex]) {
            $slug = Str::slug($name);
            $cv[$slug] = OptionValue::updateOrCreate(['option_type_id' => $color->id, 'slug' => $slug], ['value' => $name, 'hex' => $hex, 'position' => $i]);
        }
        foreach (['Leather', 'Suede', 'Canvas', 'Synthetic', 'Knit'] as $i => $m) {
            OptionValue::updateOrCreate(['option_type_id' => $material->id, 'slug' => Str::slug($m)], ['value' => $m, 'position' => $i]);
        }

        // ---- Size guides ----
        $mensGuide = SizeGuide::updateOrCreate(['slug' => 'mens-footwear'], [
            'name' => "Men's footwear",
            'unit_note' => 'Foot length is measured heel to longest toe, in centimetres.',
            'columns' => ['EU', 'UK', 'US', 'Foot length (cm)'],
            'rows' => [['39', '6', '7', '24.5'], ['40', '6.5', '7.5', '25.0'], ['41', '7.5', '8.5', '25.7'], ['42', '8', '9', '26.3'], ['43', '9', '10', '27.0'], ['44', '9.5', '10.5', '27.7'], ['45', '10.5', '11.5', '28.3']],
            'fit_tips' => "If you are between sizes, choose the larger size. Leather relaxes slightly with wear.\nWide feet: consider going up half a size.",
            'measure_help' => 'Stand on a sheet of paper, mark your heel and longest toe, and measure the distance in cm. Measure both feet and use the longer one.',
        ]);
        $womensGuide = SizeGuide::updateOrCreate(['slug' => 'womens-footwear'], [
            'name' => "Women's footwear",
            'unit_note' => 'Foot length is measured heel to longest toe, in centimetres.',
            'columns' => ['EU', 'UK', 'US', 'Foot length (cm)'],
            'rows' => [['36', '3', '5', '22.8'], ['37', '4', '6', '23.5'], ['38', '5', '7', '24.1'], ['39', '6', '8', '24.8'], ['40', '7', '9', '25.4'], ['41', '8', '10', '26.0']],
            'fit_tips' => 'If you are between sizes, choose the larger size.',
            'measure_help' => 'Stand on a sheet of paper, mark your heel and longest toe, and measure the distance in cm.',
        ]);

        // ---- Categories (footwear first, structure ready for more) ----
        $opts = [$size->id, $color->id, $material->id];
        $root = fn ($name, $pos, $extra = []) => Category::updateOrCreate(['slug' => Str::slug($name)], array_merge(['name' => $name, 'position' => $pos, 'option_type_ids' => $opts], $extra));
        $men = $root('Men', 1, ['size_guide_id' => $mensGuide->id, 'description' => 'Considered footwear for men.']);
        $women = $root('Women', 2, ['size_guide_id' => $womensGuide->id, 'description' => 'Considered footwear for women.']);
        $sub = fn ($parent, $name, $pos, $guide) => Category::updateOrCreate(['slug' => Str::slug($parent->name.' '.$name)], ['parent_id' => $parent->id, 'name' => $name, 'position' => $pos, 'size_guide_id' => $guide->id, 'option_type_ids' => $opts]);
        $menSneakers = $sub($men, 'Sneakers', 1, $mensGuide);
        $menFormal = $sub($men, 'Formal Shoes', 2, $mensGuide);
        $menLoafers = $sub($men, 'Loafers', 3, $mensGuide);
        $menSandals = $sub($men, 'Sandals & Chappals', 4, $mensGuide);
        $womenFlats = $sub($women, 'Flats', 1, $womensGuide);
        $womenHeels = $sub($women, 'Heels', 2, $womensGuide);
        $womenSneakers = $sub($women, 'Sneakers', 3, $womensGuide);

        // ---- Sample catalogue (clearly demo data: replace via admin) ----
        $demo = [
            ['ZAARI Classic Sneaker', 'ZR-SNK-001', $menSneakers, 'men', 8900, null, ['black', 'white'], range(39, 44), 'Clean low-top sneaker in smooth leather with a cushioned insole.', ['Material' => 'Leather', 'Sole' => 'Rubber'], true, true, 'Leather', 'new'],
            ['ZAARI Suede Court', 'ZR-SNK-002', $menSneakers, 'men', 9500, 7900, ['tan', 'navy'], range(40, 45), 'Retro court silhouette in soft suede.', ['Material' => 'Suede', 'Sole' => 'Rubber'], true, false, 'Suede', null],
            ['ZAARI Oxford Plain-Toe', 'ZR-FRM-001', $menFormal, 'men', 12500, null, ['black', 'brown'], range(40, 44), 'Hand-finished plain-toe oxford for occasions that matter.', ['Material' => 'Leather', 'Sole' => 'Leather'], true, true, 'Leather', null],
            ['ZAARI Penny Loafer', 'ZR-LFR-001', $menLoafers, 'men', 10500, null, ['brown', 'black'], range(40, 44), 'Slip-on loafer with a flexible, lightweight sole.', ['Material' => 'Leather'], false, true, 'Leather', 'new'],
            ['ZAARI Kolhapuri Chappal', 'ZR-SND-001', $menSandals, 'men', 4900, 3900, ['tan', 'brown'], range(40, 45), 'Traditional chappal, reimagined with a cushioned footbed.', ['Material' => 'Leather'], false, false, 'Leather', null],
            ['ZAARI Ballet Flat', 'ZR-FLT-001', $womenFlats, 'women', 6900, null, ['black', 'beige'], range(36, 40), 'Everyday ballet flat with a padded insole.', ['Material' => 'Synthetic'], true, false, 'Synthetic', 'new'],
            ['ZAARI Block Heel', 'ZR-HLS-001', $womenHeels, 'women', 8500, 6900, ['black', 'gold'], range(36, 40), 'Comfortable 2.5-inch block heel, steady from day to night.', ['Material' => 'Synthetic', 'Heel height' => '2.5 in'], false, true, 'Synthetic', null],
            ['ZAARI Everyday Sneaker', 'ZR-SNK-003', $womenSneakers, 'women', 8200, null, ['white', 'beige'], range(36, 41), 'Minimal everyday sneaker that goes with everything.', ['Material' => 'Leather'], true, true, 'Leather', 'new'],
        ];

        $stockPattern = [5, 8, 3, 0, 6, 4, 2, 7];
        foreach ($demo as $n => [$name, $sku, $cat, $gender, $price, $sale, $cols, $sizes, $desc, $specs, $feat, $best, $mat, $badge]) {
            $product = Product::updateOrCreate(['sku' => $sku], [
                'category_id' => $cat->id,
                'size_guide_id' => $cat->size_guide_id,
                'name' => $name,
                'slug' => Str::slug($name),
                'brand' => 'ZAARI',
                'gender' => $gender,
                'short_description' => $desc,
                'description' => "<p>{$desc}</p><p>Demo product: replace this copy and the placeholder photography from the admin panel.</p>",
                'price' => $price,
                'sale_price' => $sale,
                'status' => 'active',
                'is_featured' => $feat,
                'is_best_seller' => $best,
                'is_trending' => $n % 3 === 0,
                'published_at' => now()->subDays(10 - $n),
                'badges' => $badge ? ['New'] : [],
                'specs' => $specs,
                'fit_note' => 'True to size. Consider sizing up if between sizes.',
                'meta_title' => $name.' | ZAARI',
            ]);
            $product->images()->delete();
            $pos = 0;
            foreach ($cols as $c) {
                $hex = ltrim($colors[$c][1], '#');
                foreach (['Front view', 'Side view', 'Detail'] as $view) {
                    ProductImage::create(['product_id' => $product->id, 'color_value_id' => $cv[$c]->id, 'path' => 'placeholder:'.$hex, 'alt' => "{$name} in {$colors[$c][0]}, {$view}", 'position' => $pos++]);
                }
            }
            $matVal = OptionValue::where('option_type_id', $material->id)->where('slug', Str::slug($mat))->first();
            $i = 0;
            foreach ($cols as $c) {
                foreach ($sizes as $s) {
                    $vsku = "{$sku}-".strtoupper(substr($c, 0, 3))."-{$s}";
                    $variant = ProductVariant::firstOrCreate(['sku' => $vsku], ['product_id' => $product->id, 'stock' => 0, 'low_stock_threshold' => 3]);
                    $variant->optionValues()->syncWithoutDetaching([OptionValue::where('option_type_id', $size->id)->where('slug', (string) $s)->first()->id, $cv[$c]->id, $matVal->id]);
                    $stock = $stockPattern[($i + $n) % count($stockPattern)];
                    if ($variant->wasRecentlyCreated) {
                        $variant->update(['stock' => $stock]);
                        InventoryMovement::create(['product_variant_id' => $variant->id, 'change' => $stock, 'stock_after' => $stock, 'type' => 'initial', 'note' => 'Demo seed']);
                    }
                    $i++;
                }
            }
        }

        // ---- Collections ----
        $new = Collection::updateOrCreate(['slug' => 'new-arrivals'], ['name' => 'New Arrivals', 'description' => 'The latest from ZAARI.', 'is_featured' => true, 'position' => 1]);
        $essentials = Collection::updateOrCreate(['slug' => 'everyday-essentials'], ['name' => 'Everyday Essentials', 'description' => 'Pairs you will reach for every day.', 'is_featured' => true, 'position' => 2]);
        $occasion = Collection::updateOrCreate(['slug' => 'occasion-wear'], ['name' => 'Occasion Wear', 'description' => 'For weddings, work and everything formal.', 'is_featured' => true, 'position' => 3]);
        $new->products()->syncWithoutDetaching(Product::whereIn('sku', ['ZR-SNK-001', 'ZR-LFR-001', 'ZR-FLT-001', 'ZR-SNK-003'])->pluck('id'));
        $essentials->products()->syncWithoutDetaching(Product::whereIn('sku', ['ZR-SNK-001', 'ZR-SNK-002', 'ZR-FLT-001', 'ZR-SND-001'])->pluck('id'));
        $occasion->products()->syncWithoutDetaching(Product::whereIn('sku', ['ZR-FRM-001', 'ZR-HLS-001', 'ZR-LFR-001'])->pluck('id'));

        // ---- Shipping (placeholder rates: adjust in admin) ----
        if (ShippingRate::count() === 0) {
            $now = now();
            foreach ([
                ['Major cities', null, 'Lahore', 250, 5000, 1, 3, 20],
                ['Major cities', null, 'Karachi', 250, 5000, 2, 4, 20],
                ['Major cities', null, 'Islamabad', 250, 5000, 2, 3, 20],
                ['Rest of Pakistan', null, null, 350, 5000, 3, 6, 1],
                ['Remote regions', 'Gilgit-Baltistan', null, 500, 8000, 5, 9, 10],
            ] as [$name, $prov, $city, $rate, $free, $emin, $emax, $prio]) {
                ShippingRate::create(['name' => $name, 'province' => $prov, 'city' => $city, 'rate' => $rate, 'free_over' => $free, 'eta_min' => $emin, 'eta_max' => $emax, 'priority' => $prio, 'is_active' => true]);
            }
        }

        Coupon::updateOrCreate(['code' => 'WELCOME10'], ['description' => '10% off your first order (demo)', 'type' => 'percent', 'value' => 10, 'min_subtotal' => 3000, 'max_discount' => 2000, 'per_user_limit' => 1, 'is_active' => true]);

        // ---- Content ----
        $page = fn ($slug, $title, $html) => Page::updateOrCreate(['slug' => $slug], ['title' => $title, 'content' => $html, 'meta_title' => $title.' | ZAARI']);
        $page('about', 'About ZAARI', '<p>ZAARI is a Pakistani footwear brand built around considered design, honest materials and a fit you can trust. We begin with footwear and are growing into a complete lifestyle label.</p><p><em>Edit this page from Admin → Pages.</em></p>');
        $page('contact', 'Contact Us', '<p>We are here to help with orders, sizing and exchanges. Reach us on WhatsApp or email support@zaari.pk.</p>');
        $page('shipping-policy', 'Shipping Policy', '<p>We deliver across Pakistan. Delivery usually takes 2–6 working days depending on your city. Orders above the free-shipping threshold ship free. Placeholder policy: review and edit before launch.</p>');
        $page('return-exchange-policy', 'Return & Exchange Policy', '<p>You can request an exchange or return within 7 days of delivery. Items must be unworn, in original packaging with all tags. Placeholder policy: review and edit before launch; the window is configurable in Admin → Settings.</p>');
        $page('privacy-policy', 'Privacy Policy', '<p>Placeholder: replace with your privacy policy before launch. We collect only the information needed to process orders and, with your consent, send marketing messages. You can unsubscribe at any time.</p>');
        $page('terms-and-conditions', 'Terms & Conditions', '<p>Placeholder: replace with your terms and conditions before launch.</p>');

        foreach ([
            ['orders', 'How long does delivery take?', 'Most orders arrive in 2–6 working days depending on your city.'],
            ['orders', 'Do you offer Cash on Delivery?', 'Yes, Cash on Delivery is available across Pakistan.'],
            ['sizing', 'How do I find my size?', 'Use the size guide on every product page. If you are between sizes, we recommend sizing up.'],
            ['returns', 'Can I exchange my size?', 'Yes. Request an exchange from your account within the return window and we will guide you.'],
        ] as $i => [$g, $q, $a]) {
            Faq::updateOrCreate(['question' => $q], ['group' => $g, 'answer' => $a, 'position' => $i]);
        }

        // ---- Menus ----
        if (MenuItem::count() === 0) {
            $groups = [
                'header' => [['New Arrivals', '/collections/new-arrivals'], ['Men', '/category/men'], ['Women', '/category/women'], ['Collections', '/collections'], ['Sale', '/shop?sale=1']],
                'footer_shop' => [['Shop all', '/shop'], ['New Arrivals', '/collections/new-arrivals'], ['Sale', '/shop?sale=1']],
                'footer_help' => [['Size Guide', '/size-guide'], ['Shipping', '/page/shipping-policy'], ['Returns & Exchanges', '/page/return-exchange-policy'], ['FAQs', '/faqs'], ['Track Order', '/track-order'], ['Contact', '/page/contact']],
                'footer_company' => [['About ZAARI', '/page/about'], ['Journal', '/journal'], ['Privacy Policy', '/page/privacy-policy'], ['Terms & Conditions', '/page/terms-and-conditions']],
            ];
            foreach ($groups as $loc => $items) {
                foreach ($items as $i => [$l, $u]) {
                    MenuItem::create(['location' => $loc, 'label' => $l, 'url' => $u, 'position' => $i]);
                }
            }
        }

        // ---- Homepage ----
        if (Banner::count() === 0) {
            Banner::create(['placement' => 'hero', 'eyebrow' => 'New season', 'title' => 'Footwear, considered.', 'subtitle' => 'Premium design, honest materials, a fit you can trust.', 'cta_label' => 'Shop new arrivals', 'link' => '/collections/new-arrivals', 'position' => 1]);
            Banner::create(['placement' => 'promo', 'eyebrow' => 'Men', 'title' => 'The everyday sneaker', 'cta_label' => 'Shop men', 'link' => '/category/men', 'position' => 1]);
            Banner::create(['placement' => 'promo', 'eyebrow' => 'Women', 'title' => 'Flats & heels', 'cta_label' => 'Shop women', 'link' => '/category/women', 'position' => 2]);
        }
        if (HomepageSection::count() === 0) {
            foreach ([
                ['hero', null, null, []],
                ['collections', 'Shop by collection', null, []],
                ['products', 'New arrivals', 'Fresh from the studio', ['source' => 'new', 'limit' => 8, 'link' => '/collections/new-arrivals']],
                ['promo', null, null, []],
                ['products', 'Best sellers', 'Most loved by our customers', ['source' => 'best_sellers', 'limit' => 4, 'link' => '/shop?sort=popular']],
                ['story', null, null, []],
                ['products', 'Featured', null, ['source' => 'featured', 'limit' => 4, 'link' => '/shop']],
                ['testimonials', 'What customers say', null, []],
                ['newsletter', 'Join the ZAARI list', 'New arrivals and private offers, no spam.', []],
            ] as $i => [$type, $title, $subtitle, $cfg]) {
                HomepageSection::create(['type' => $type, 'title' => $title, 'subtitle' => $subtitle, 'config' => $cfg, 'position' => $i]);
            }
        }
        $this->call(DemoImageSeeder::class);

        // Testimonials intentionally left empty: add real customer testimonials in admin. No fabricated reviews.
    }
}
