<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\OptionType;
use App\Models\SizeGuide;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every generic admin screen (categories, coupons, banners, pages, FAQs...) must really create, edit and delete a record.
 * A pre-existing bug made every save return HTTP 500 because a method called after saving did not exist.
 */
class AdminResourcesTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        $u = User::factory()->create(); $u->forceFill(['role' => 'admin', 'is_active' => true])->save();

        return $u;
    }

    /** Returns null when the response is a clean redirect, otherwise a short description of what went wrong. */
    protected function problem($res): ?string
    {
        if ($res->getStatusCode() >= 500) return 'HTTP '.$res->getStatusCode().' '.substr((string) ($res->exception?->getMessage() ?? ''), 0, 160);
        try { $res->assertSessionHasNoErrors(); } catch (\Throwable $e) { return 'validation: '.substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 220); }

        return null;
    }

    /** Build a valid form payload from a resource's field definition. */
    protected function payload(array $cfg, string $key, int $n): array
    {
        $cat = Category::firstOrCreate(['slug' => 'seed-cat'], ['name' => 'Seed', 'is_active' => true]);
        $guide = SizeGuide::firstOrCreate(['slug' => 'seed-guide'], ['name' => 'Seed guide', 'columns' => ['EU'], 'rows' => [['40']]]);
        $type = OptionType::firstOrCreate(['slug' => 'seed-type'], ['name' => 'Seed type', 'display' => 'button']);
        $data = [];
        foreach ($cfg['fields'] as $name => $f) {
            $rules = (string) ($f['rules'] ?? '');
            $isRequired = str_contains($rules, 'required');
            switch ($f['type']) {
                case 'checkbox': $data[$name] = 1; break;
                case 'number': $data[$name] = 1; break;
                case 'select':
                    $opts = $f['options'] ?? [];
                    if (is_array($opts)) $data[$name] = array_key_first($opts);
                    else $data[$name] = match ($opts) { 'categories' => $cat->id, 'size_guides' => $guide->id, 'option_types' => $type->id, 'provinces' => 'Punjab', default => null };
                    if ($data[$name] === null && ! $isRequired) unset($data[$name]);
                    break;
                case 'multiselect': $data[$name] = []; break;
                case 'list': $data[$name] = 'one, two'; break;
                case 'grid': $data[$name] = "a, b\nc, d"; break;
                case 'json': $data[$name] = '{}'; break;
                case 'datetime': case 'image': break;
                default:
                    if ($name === 'slug' || (str_contains($rules, 'alpha_dash') && ! $isRequired)) break; // auto-generated
                    if ($name === 'hex') { $data[$name] = '#112233'; break; }
                    if (str_contains($rules, 'email')) $data[$name] = "t{$n}@example.com";
                    elseif (str_contains($rules, 'url')) $data[$name] = 'https://example.com/'.$n;
                    elseif (str_contains($rules, 'in:')) { preg_match('/in:([^|]+)/', $rules, $m); $data[$name] = explode(',', $m[1])[0]; }
                    elseif ($name === 'code') $data[$name] = 'TEST'.$n.strtoupper(substr(md5($key), 0, 4));
                    elseif ($name === 'location') $data[$name] = 'header';
                    elseif ($name === 'url') $data[$name] = '/shop';
                    else $data[$name] = "Test {$name} {$n}";
            }
        }

        return $data;
    }

    public function test_every_admin_resource_can_be_created_edited_and_deleted(): void
    {
        $admin = $this->admin();
        $keys = array_keys(config('admin_resources'));
        $this->assertGreaterThanOrEqual(13, count($keys));
        $failures = [];

        foreach ($keys as $i => $key) {
            $cfg = config('admin_resources.'.$key);
            $model = $cfg['model'];
            foreach (["/admin/r/$key", "/admin/r/$key/create"] as $url) {
                $g = $this->actingAs($admin)->get($url);
                if ($g->getStatusCode() !== 200) $failures[] = "GET $url: HTTP ".$g->getStatusCode().' '.substr((string) ($g->exception?->getMessage() ?? ''), 0, 160);
            }

            $payload = $this->payload($cfg, $key, $i + 1); // may create helper rows, so build it before counting
            $before = $model::count();
            $res = $this->actingAs($admin)->post("/admin/r/$key", $payload);
            if ($p = $this->problem($res)) { $failures[] = "$key create: $p"; continue; }
            if ($model::count() !== $before + 1) { $failures[] = "$key create: row not stored"; continue; }

            $row = $model::latest('id')->first();
            $g = $this->actingAs($admin)->get("/admin/r/$key/{$row->id}/edit");
            if ($g->getStatusCode() !== 200) { $failures[] = "GET edit $key: HTTP ".$g->getStatusCode().' '.substr((string) ($g->exception?->getMessage() ?? ''), 0, 160); }
            $g = $this->actingAs($admin)->get("/admin/r/$key");
            if ($g->getStatusCode() !== 200) { $failures[] = "GET list $key (with a row): HTTP ".$g->getStatusCode().' '.substr((string) ($g->exception?->getMessage() ?? ''), 0, 160); }
            $upd = $this->actingAs($admin)->put("/admin/r/$key/{$row->id}", $this->payload($cfg, $key, $i + 1));
            if ($p = $this->problem($upd)) { $failures[] = "$key update: $p"; continue; }

            $del = $this->actingAs($admin)->delete("/admin/r/$key/{$row->id}");
            if ($p = $this->problem($del)) { $failures[] = "$key delete: $p"; continue; }
            if ($model::count() !== $before) $failures[] = "$key delete: row still there";
        }

        $this->assertSame([], $failures, implode("\n", $failures));
    }

    public function test_staff_without_the_permission_cannot_use_a_generic_admin_screen(): void
    {
        $staff = User::factory()->create(); $staff->forceFill(['role' => 'staff', 'is_active' => true])->save();
        // staff may work on orders/inventory but not on catalogue content or settings-level resources
        $this->actingAs($staff)->get('/admin/r/shipping-rates')->assertForbidden();
        $this->actingAs($staff)->post('/admin/r/shipping-rates', ['name' => 'x', 'rate' => 1])->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/admin/r/faqs')->assertForbidden();
    }
}
