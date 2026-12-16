<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionImage;
use App\Models\User;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Tests\Unit\WebpEncoderTest;

/**
 * Images on a request: whoever may edit the request adds and removes them,
 * whoever may read it gets them through an authorised endpoint, at a stable
 * URL the browser caches. The stored file is always WebP on a private disk.
 */
class SubmissionImageTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $submitter;

    private Submission $request;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->project = Project::factory()->create();
        $this->submitter = $this->member('stakeholder');
        $this->request = Submission::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->submitter->id]);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        $this->project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function upload(?User $as = null, ?UploadedFile $file = null)
    {
        return $this->actingAs($as ?? $this->submitter)->post(
            route('api.projects.submissions.images.store', [$this->project, $this->request]),
            ['image' => $file ?? UploadedFile::fake()->image('shot.png', 800, 600)],
            ['Accept' => 'application/json'],
        );
    }

    private function storedImage(): SubmissionImage
    {
        $this->upload()->assertCreated();

        return $this->request->images()->firstOrFail();
    }

    // --- Store ---------------------------------------------------------------

    public function test_the_submitter_adds_an_image_stored_as_webp(): void
    {
        $response = $this->upload()->assertCreated();

        $image = $this->request->images()->firstOrFail();
        Storage::disk('local')->assertExists($image->path);
        $this->assertStringEndsWith('.webp', $image->path);
        $this->assertSame('image/webp', (new \finfo(FILEINFO_MIME_TYPE))->buffer(Storage::disk('local')->get($image->path)));
        $this->assertSame([800, 600], [$image->width, $image->height]);
        $response->assertJsonPath('data.images.0.id', $image->id)
            ->assertJsonPath('data.images.0.width', 800);
        $this->assertNotEmpty($response->json('data.images.0.url'));
    }

    public function test_a_large_image_is_scaled_to_1920_on_its_longest_side(): void
    {
        $this->upload(file: UploadedFile::fake()->image('wide.png', 3000, 1000))->assertCreated();

        $image = $this->request->images()->firstOrFail();
        $this->assertSame([1920, 640], [$image->width, $image->height]);
    }

    public function test_the_product_owner_adds_an_image_to_someone_elses_request(): void
    {
        $this->upload($this->member('product-owner'))->assertCreated();
    }

    public function test_a_member_who_may_not_edit_the_request_cannot_add_an_image(): void
    {
        $this->upload($this->member('developer'))->assertForbidden();
        $this->upload($this->member('stakeholder'))->assertForbidden();
        $this->assertSame(0, $this->request->images()->count());
    }

    public function test_a_non_member_gets_404(): void
    {
        $this->upload(User::factory()->create(['is_admin' => false]))->assertNotFound();
    }

    public function test_a_guest_is_unauthorized(): void
    {
        $this->post(route('api.projects.submissions.images.store', [$this->project, $this->request]), [], ['Accept' => 'application/json'])
            ->assertUnauthorized();
    }

    public function test_an_upload_over_3_mb_is_refused(): void
    {
        $this->upload(file: UploadedFile::fake()->image('big.png')->size(3073))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image' => 'at most 3 MB']);
    }

    public function test_the_size_cap_comes_from_config(): void
    {
        config(['limits.image_max_mb' => 1]);

        $this->upload(file: UploadedFile::fake()->image('big.png')->size(1025))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image' => 'at most 1 MB']);
        $this->upload(file: UploadedFile::fake()->image('ok.png', 40, 30)->size(1000))->assertCreated();
    }

    public function test_an_image_over_the_pixel_cap_is_refused(): void
    {
        config(['limits.image_max_megapixels' => 40]);
        $file = UploadedFile::fake()->createWithContent('bomb.png', WebpEncoderTest::header(20000, 20000));

        $this->upload(file: $file)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image' => 'at most 40 megapixels']);
        $this->assertSame(0, $this->request->images()->count());
    }

    public function test_a_file_that_is_not_an_image_is_refused(): void
    {
        $this->upload(file: UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image' => 'JPEG, PNG, GIF or WebP']);
    }

    public function test_a_broken_image_is_refused(): void
    {
        $this->upload(file: UploadedFile::fake()->createWithContent('broken.png', "\x89PNG\r\n\x1a\nnot really"))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image');
    }

    // --- Read ----------------------------------------------------------------

    public function test_every_member_sees_the_images_of_a_request(): void
    {
        $image = $this->storedImage();

        $this->actingAs($this->member('developer'))
            ->getJson("/api/projects/{$this->project->slug}/submissions/{$this->request->id}")
            ->assertOk()
            ->assertJsonPath('data.images.0.id', $image->id);

        $this->actingAs($this->member('stakeholder'))
            ->getJson("/api/projects/{$this->project->slug}/submissions")
            ->assertOk()
            ->assertJsonPath('data.0.images.0.id', $image->id);
    }

    public function test_a_payload_links_each_image_to_its_endpoint_with_a_stable_url(): void
    {
        $image = $this->storedImage();
        $url = route('api.projects.submissions.images.show', [$this->project, $this->request, $image]);
        $read = fn () => $this->actingAs($this->member('developer'))
            ->getJson("/api/projects/{$this->project->slug}/submissions/{$this->request->id}")
            ->assertOk()
            ->json('data.images.0.url');

        $this->assertSame($url, $read());
        $this->travel(1)->hours();
        $this->assertSame($url, $read());
    }

    public function test_a_member_gets_the_image_with_a_long_private_cache(): void
    {
        $image = $this->storedImage();

        $response = $this->actingAs($this->member('stakeholder'))
            ->get(route('api.projects.submissions.images.show', [$this->project, $this->request, $image]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp');

        $cache = $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cache);
        $this->assertStringContainsString('max-age=31536000', $cache);
        $this->assertStringContainsString('immutable', $cache);
        $this->assertSame(Storage::disk('local')->get($image->path), $response->streamedContent());
    }

    public function test_a_non_member_cannot_get_an_image(): void
    {
        $image = $this->storedImage();
        $outsider = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);

        $this->actingAs($outsider)
            ->get(route('api.projects.submissions.images.show', [$this->project, $this->request, $image]))
            ->assertNotFound();
    }

    public function test_a_guest_cannot_get_an_image(): void
    {
        // Stored directly: an upload would sign the test in.
        Storage::disk('local')->put('request-images/a.webp', 'webp');
        $image = $this->request->images()->create(['path' => 'request-images/a.webp', 'width' => 1, 'height' => 1, 'size' => 4]);

        $this->getJson(route('api.projects.submissions.images.show', [$this->project, $this->request, $image]))
            ->assertUnauthorized();
    }

    public function test_an_image_through_another_request_is_404(): void
    {
        $image = $this->storedImage();
        $other = Submission::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->submitter->id]);

        $this->actingAs($this->submitter)
            ->get(route('api.projects.submissions.images.show', [$this->project, $other, $image]))
            ->assertNotFound();
    }

    public function test_an_image_whose_file_is_gone_is_404(): void
    {
        $image = $this->storedImage();
        Storage::disk('local')->delete($image->path);

        $this->actingAs($this->submitter)
            ->get(route('api.projects.submissions.images.show', [$this->project, $this->request, $image]))
            ->assertNotFound();
    }

    public function test_an_agent_gets_404_for_an_image_whose_file_is_gone(): void
    {
        // Stored directly: an upload would sign the test in, and a session and a token can't share requests.
        $image = $this->request->images()->create(['path' => 'request-images/gone.webp', 'width' => 1, 'height' => 1, 'size' => 4]);

        $this->asAgentOf($this->submitter)
            ->get(route('api.agent.projects.submissions.images.show', [$this->project, $this->request, $image]))
            ->assertNotFound();
    }

    public function test_the_disk_does_not_serve_the_files_itself(): void
    {
        $image = $this->storedImage();

        $this->get('/storage/'.$image->path)->assertNotFound();
    }

    // --- Destroy -------------------------------------------------------------

    public function test_the_submitter_removes_an_image_and_gets_the_request_back(): void
    {
        $image = $this->storedImage();

        $this->actingAs($this->submitter)
            ->deleteJson(route('api.projects.submissions.images.destroy', [$this->project, $this->request, $image]))
            ->assertOk()
            ->assertJsonPath('data.id', $this->request->id)
            ->assertJsonPath('data.images', []);

        $this->assertModelMissing($image);
        Storage::disk('local')->assertMissing($image->path);
    }

    public function test_a_member_who_may_not_edit_the_request_cannot_remove_an_image(): void
    {
        $image = $this->storedImage();

        $this->actingAs($this->member('developer'))
            ->deleteJson(route('api.projects.submissions.images.destroy', [$this->project, $this->request, $image]))
            ->assertForbidden();
        $this->assertModelExists($image);
    }

    public function test_an_image_of_another_request_is_404(): void
    {
        $image = $this->storedImage();
        $other = Submission::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->submitter->id]);

        $this->actingAs($this->submitter)
            ->deleteJson(route('api.projects.submissions.images.destroy', [$this->project, $other, $image]))
            ->assertNotFound();
    }

    public function test_deleting_a_request_deletes_its_images(): void
    {
        $image = $this->storedImage();

        $this->actingAs($this->member('product-owner'))
            ->postJson(route('api.projects.submissions.destroy-many', $this->project), ['ids' => [$this->request->id]])
            ->assertNoContent();

        $this->assertModelMissing($image);
        Storage::disk('local')->assertMissing($image->path);
    }

    // --- Agent surface -------------------------------------------------------

    private function asAgentOf(User $owner)
    {
        $token = AgentToken::mint($owner, 'agent', [$this->project])->plainTextToken;

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_an_agent_adds_lists_and_removes_images(): void
    {
        $agent = $this->asAgentOf($this->submitter);

        $id = $agent->post(
            route('api.agent.projects.submissions.images.store', [$this->project, $this->request]),
            ['image' => UploadedFile::fake()->image('shot.jpg', 640, 480)],
            ['Accept' => 'application/json'],
        )->assertCreated()->json('data.images.0.id');

        $url = $agent->getJson("/api/agent/v1/projects/{$this->project->slug}/submissions/{$this->request->id}")
            ->assertOk()
            ->assertJsonPath('data.images.0.id', $id)
            ->assertJsonStructure(['data' => ['images' => [['id', 'url', 'width', 'height', 'size']]]])
            ->json('data.images.0.url');
        $this->assertSame(route('api.agent.projects.submissions.images.show', [$this->project, $this->request, $id]), $url);
        $agent->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');

        $agent->deleteJson(route('api.agent.projects.submissions.images.destroy', [$this->project, $this->request, $id]))
            ->assertNoContent();
        $this->assertSame(0, $this->request->images()->count());
    }

    public function test_an_agent_whose_owner_may_not_edit_cannot_add_an_image(): void
    {
        $this->asAgentOf($this->member('developer'))->post(
            route('api.agent.projects.submissions.images.store', [$this->project, $this->request]),
            ['image' => UploadedFile::fake()->image('shot.png', 10, 10)],
            ['Accept' => 'application/json'],
        )->assertForbidden();
    }

    public function test_an_agent_hard_delete_removes_the_image_files(): void
    {
        // All through the agent: a session login and a token can't share a test's requests.
        $agent = $this->asAgentOf($this->member('product-owner'));
        $agent->post(
            route('api.agent.projects.submissions.images.store', [$this->project, $this->request]),
            ['image' => UploadedFile::fake()->image('shot.png', 10, 10)],
            ['Accept' => 'application/json'],
        )->assertCreated();
        $image = $this->request->images()->firstOrFail();

        $agent->deleteJson("/api/agent/v1/projects/{$this->project->slug}/submissions/{$this->request->id}")
            ->assertNoContent();

        Storage::disk('local')->assertMissing($image->path);
    }
}
