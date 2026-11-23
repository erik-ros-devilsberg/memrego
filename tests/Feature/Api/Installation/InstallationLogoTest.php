<?php

namespace Tests\Feature\Api\Installation;

use App\Models\Installation;
use Illuminate\Http\UploadedFile;
use Tests\Unit\WebpEncoderTest;

class InstallationLogoTest extends InstallationTestCase
{
    private function upload($as, ?UploadedFile $file = null)
    {
        return $this->actingAs($as)->post(
            route('api.installation.logo.store'),
            ['logo' => $file ?? UploadedFile::fake()->image('logo.png', 400, 100)],
            ['Accept' => 'application/json'],
        );
    }

    public function test_the_size_cap_comes_from_config(): void
    {
        config(['limits.image_max_mb' => 1]);

        $this->upload($this->admin(), UploadedFile::fake()->image('logo.png')->size(1025))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['logo' => 'at most 1 MB']);
    }

    public function test_a_logo_over_the_pixel_cap_is_refused(): void
    {
        config(['limits.image_max_megapixels' => 40]);
        $file = UploadedFile::fake()->createWithContent('bomb.png', WebpEncoderTest::header(20000, 20000));

        $this->upload($this->admin(), $file)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['logo' => 'at most 40 megapixels']);
    }

    public function test_an_admin_uploads_a_logo_stored_as_webp(): void
    {
        $response = $this->upload($this->admin())
            ->assertCreated()
            ->assertJsonPath('data.logo.width', 400)
            ->assertJsonPath('data.logo.height', 100);

        $installation = Installation::current();
        $this->assertStringEndsWith('.webp', $installation->logo_path);
        Installation::disk()->assertExists($installation->logo_path);
        $this->assertStringStartsWith('/api/installation/logo?v=', $response->json('data.logo.url'));
    }

    public function test_anyone_gets_the_logo_without_signing_in_at_a_cached_url(): void
    {
        $url = $this->upload($this->admin())->json('data.logo.url');
        auth()->guard('web')->logout();

        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->assertStringContainsString('immutable', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('public', $response->headers->get('Cache-Control'));
    }

    public function test_without_a_logo_the_logo_route_is_not_found(): void
    {
        $this->get(route('api.installation.logo.show'))->assertNotFound();
    }

    public function test_a_new_logo_replaces_the_old_file_and_changes_the_url(): void
    {
        $admin = $this->admin();
        $first = $this->upload($admin)->json('data.logo.url');
        $oldPath = Installation::current()->logo_path;

        $second = $this->upload($admin)->json('data.logo.url');

        $this->assertNotSame($first, $second);
        Installation::disk()->assertMissing($oldPath);
        Installation::disk()->assertExists(Installation::current()->logo_path);
    }

    public function test_an_admin_removes_the_logo(): void
    {
        $admin = $this->admin();
        $this->upload($admin);
        $path = Installation::current()->logo_path;

        $this->actingAs($admin)->deleteJson(route('api.installation.logo.destroy'))
            ->assertOk()
            ->assertJsonPath('data.logo', null);

        Installation::disk()->assertMissing($path);
        $this->assertNull(Installation::current()->logo_path);
    }

    public function test_only_raster_images_are_accepted(): void
    {
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->upload($this->admin(), $svg)->assertUnprocessable()->assertJsonValidationErrors('logo');
        $this->assertSame(0, Installation::count());
    }

    public function test_a_non_admin_may_not_upload_or_remove(): void
    {
        $user = $this->user();

        $this->upload($user)->assertForbidden();
        $this->actingAs($user)->deleteJson(route('api.installation.logo.destroy'))->assertForbidden();
    }
}
