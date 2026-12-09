<?php

namespace Tests\Feature\Showroom;

use App\Models\Setting;
use App\Models\User;
use App\Support\Showroom;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShowroomMusicTest extends TestCase
{
    use RefreshDatabase, MakesProducts;

    private function admin(): User
    {
        $u = User::factory()->create();
        $u->forceFill(['role' => 'admin', 'is_active' => true])->save();

        return $u;
    }

    private function save(array $extra = [])
    {
        return $this->actingAs($this->admin())->put(route('admin.showroom.update'), array_merge([
            'title' => 'T', 'subtitle' => 'S', 'screen_text' => 'X', 'quality' => 'auto', 'enabled' => 1, 'audio' => 1,
        ], $extra));
    }

    public function test_no_music_means_the_built_in_sound(): void
    {
        $this->stockedProduct();
        $this->get('/virtual-store')->assertOk()->assertSee('data-music=""', false);
    }

    public function test_admin_can_upload_music_and_the_store_uses_it(): void
    {
        Storage::fake('public');
        $this->stockedProduct();
        $this->save(['music' => UploadedFile::fake()->create('track.mp3', 500, 'audio/mpeg')])->assertSessionHasNoErrors();

        $path = Setting::get('showroom_music');
        $this->assertStringStartsWith('showroom/music/', $path);
        Storage::disk('public')->assertExists($path);
        $this->get('/virtual-store')->assertOk()->assertSee('data-music="'.Showroom::music().'"', false);
        $this->assertNotSame('', Showroom::music());
    }

    public function test_music_is_withheld_when_sound_is_switched_off(): void
    {
        Storage::fake('public');
        $this->stockedProduct();
        $this->save(['music' => UploadedFile::fake()->create('t.mp3', 100, 'audio/mpeg')]);
        $this->save(['audio' => 0]);
        $this->get('/virtual-store')->assertOk()->assertSee('data-music=""', false);
    }

    public function test_replacing_and_removing_deletes_the_old_file(): void
    {
        Storage::fake('public');
        $this->save(['music' => UploadedFile::fake()->create('a.mp3', 100, 'audio/mpeg')]);
        $first = Setting::get('showroom_music');
        $this->save(['music' => UploadedFile::fake()->create('b.mp3', 100, 'audio/mpeg')]);
        Storage::disk('public')->assertMissing($first);
        $second = Setting::get('showroom_music');
        $this->save(['remove_music' => 1]);
        Storage::disk('public')->assertMissing($second);
        $this->assertSame('', Showroom::music());
    }

    public function test_rejects_non_audio_and_oversize_files(): void
    {
        Storage::fake('public');
        $this->save(['music' => UploadedFile::fake()->create('x.php', 10, 'text/x-php')])->assertSessionHasErrors('music');
        $this->save(['music' => UploadedFile::fake()->create('big.mp3', 9000, 'audio/mpeg')])->assertSessionHasErrors('music');
        $this->assertSame('', Showroom::music());
    }

    public function test_player_falls_back_to_the_synth_and_shares_the_master_gain(): void
    {
        $js = file_get_contents(resource_path('js/showroom/audio.js'));
        $this->assertStringContainsString('createMediaElementSource', $js);
        $this->assertStringContainsString('startBed(true)', $js, 'a broken track falls back to the built-in bed');
        $this->assertStringContainsString("root.dataset.music", file_get_contents(resource_path('js/showroom/index.js')));
    }
}
