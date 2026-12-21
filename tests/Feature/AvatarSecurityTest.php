<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AvatarSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $otherUser;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('avatars');
        Storage::fake('public');

        $this->user = User::factory()->create();
        $this->otherUser = User::factory()->create();
    }

    private function createAvatar(User $user): string
    {
        $file = UploadedFile::fake()->image(
            'avatar.jpg',
            400,
            400
        );

        $path = $file->store('avatars', 'avatars');

        $user->update([
            'avatar' => $path,
        ]);

        return $path;
    }

    // ==================================================
    // Authentication
    // ==================================================

    public function test_guest_cannot_upload_avatar(): void
    {
        $this->post(
            '/api/profile/avatar',
            [
                'avatar' => UploadedFile::fake()->image('avatar.jpg'),
            ],
            ['Accept' => 'application/json']
        )->assertUnauthorized();

        $this->assertEmpty(
            Storage::disk('avatars')->allFiles()
        );
    }

    public function test_guest_cannot_download_avatar(): void
    {
        $path = $this->createAvatar($this->user);

        $this->getJson(
            "/api/{$path}"
        )->assertUnauthorized();
    }

    // ==================================================
    // Avatar uploads
    // ==================================================

    public function test_authenticated_user_can_upload_avatar(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->post(
            '/api/profile/avatar',
            [
                'avatar' => UploadedFile::fake()->image(
                    'avatar.jpg',
                    400,
                    400
                ),
            ],
            ['Accept' => 'application/json']
        );

        $response->assertOk()
            ->assertJsonStructure([
                'message',
                'avatar',
            ]);

        $path = $response->json('avatar');

        $this->assertMatchesRegularExpression(
            '/\Aavatars\/[a-zA-Z0-9_-]+\.jpg\z/',
            $path
        );

        $this->assertDatabaseHas('users', [
            'id' => $this->user->id,
            'avatar' => $path,
        ]);

        Storage::disk('avatars')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_png_avatar_is_accepted(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->post(
            '/api/profile/avatar',
            [
                'avatar' => UploadedFile::fake()->image(
                    'avatar.png',
                    400,
                    400
                ),
            ],
            ['Accept' => 'application/json']
        );

        $response->assertOk();

        $path = $response->json('avatar');

        $this->assertStringEndsWith('.png', $path);

        Storage::disk('avatars')->assertExists($path);
    }

    public function test_upload_cannot_modify_another_users_avatar(): void
    {
        $otherAvatar = $this->createAvatar($this->otherUser);

        Sanctum::actingAs($this->user);

        $response = $this->post(
            '/api/profile/avatar',
            [
                'user_id' => $this->otherUser->id,
                'avatar' => UploadedFile::fake()->image('new.jpg'),
            ],
            ['Accept' => 'application/json']
        );

        $response->assertOk();

        $newAvatar = $response->json('avatar');

        $this->assertDatabaseHas('users', [
            'id' => $this->user->id,
            'avatar' => $newAvatar,
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $this->otherUser->id,
            'avatar' => $otherAvatar,
        ]);

        Storage::disk('avatars')->assertExists([
            $otherAvatar,
            $newAvatar,
        ]);
    }

    public function test_uploaded_avatar_uses_generated_filename(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->post(
            '/api/profile/avatar',
            [
                'avatar' => UploadedFile::fake()->image(
                    'my-personal-photo.jpg'
                ),
            ],
            ['Accept' => 'application/json']
        );

        $response->assertOk();

        $path = $response->json('avatar');

        $this->assertStringStartsWith('avatars/', $path);

        $this->assertNotSame(
            'avatars/my-personal-photo.jpg',
            $path
        );

        Storage::disk('avatars')->assertExists($path);
    }

    // ==================================================
    // Authenticated avatar downloads
    // ==================================================

    public function test_user_can_download_own_avatar(): void
    {
        $path = $this->createAvatar($this->user);

        Sanctum::actingAs($this->user);

        $response = $this->get("/api/{$path}");

        $response->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertStringContainsString(
            'private',
            $response->headers->get('Cache-Control')
        );

        $this->assertStringContainsString(
            'no-store',
            $response->headers->get('Cache-Control')
        );

        $this->assertSame(
            Storage::disk('avatars')->get($path),
            $response->getContent()
        );
    }

    public function test_authenticated_user_can_download_another_users_avatar(): void
    {
        $path = $this->createAvatar($this->otherUser);

        Sanctum::actingAs($this->user);

        $this->get(
            "/api/{$path}"
        )->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_missing_avatar_file_returns_not_found(): void
    {
        $path = $this->createAvatar($this->user);

        Storage::disk('avatars')->delete($path);

        Sanctum::actingAs($this->user);

        $this->getJson(
            "/api/{$path}"
        )->assertNotFound();
    }

    public function test_unassigned_avatar_file_is_not_accessible(): void
    {
        $file = UploadedFile::fake()->image('orphan.jpg');

        $path = $file->store('avatars', 'avatars');

        Sanctum::actingAs($this->user);

        $this->getJson(
            "/api/{$path}"
        )->assertNotFound();

        Storage::disk('avatars')->assertExists($path);
    }

    public function test_non_image_content_is_not_served_as_avatar(): void
    {
        $path = 'avatars/invalid.jpg';

        Storage::disk('avatars')->put(
            $path,
            '<html><body>Invalid avatar</body></html>'
        );

        $this->user->update([
            'avatar' => $path,
        ]);

        Sanctum::actingAs($this->user);

        $this->getJson(
            "/api/{$path}"
        )->assertNotFound();
    }

    public function test_disallowed_avatar_extension_is_rejected(): void
    {
        $path = 'avatars/invalid.svg';

        Storage::disk('avatars')->put(
            $path,
            '<svg xmlns="http://www.w3.org/2000/svg"></svg>'
        );

        $this->user->update([
            'avatar' => $path,
        ]);

        Sanctum::actingAs($this->user);

        $this->getJson(
            "/api/{$path}"
        )->assertNotFound();
    }

    public function test_nested_avatar_path_is_rejected(): void
    {
        Sanctum::actingAs($this->user);

        $this->getJson(
            '/api/avatars/nested/avatar.jpg'
        )->assertNotFound();
    }

    public function test_avatar_endpoint_does_not_read_attachments(): void
    {
        Storage::fake(config('attachments.disk'));

        Storage::disk(config('attachments.disk'))->put(
            'secret.jpg',
            'Private attachment content'
        );

        Sanctum::actingAs($this->user);

        $this->getJson(
            '/api/avatars/attachments%2Fsecret.jpg'
        )->assertNotFound();
    }

    // ==================================================
    // Avatar replacement
    // ==================================================

    public function test_replacing_avatar_removes_old_file(): void
    {
        $oldAvatar = $this->createAvatar($this->user);

        Sanctum::actingAs($this->user);

        $response = $this->post(
            '/api/profile/avatar',
            [
                'avatar' => UploadedFile::fake()->image('new.jpg'),
            ],
            ['Accept' => 'application/json']
        );

        $response->assertOk();

        $newAvatar = $response->json('avatar');

        $this->assertNotSame($oldAvatar, $newAvatar);

        Storage::disk('avatars')->assertMissing($oldAvatar);
        Storage::disk('avatars')->assertExists($newAvatar);

        $this->assertDatabaseHas('users', [
            'id' => $this->user->id,
            'avatar' => $newAvatar,
        ]);

        $this->getJson(
            "/api/{$oldAvatar}"
        )->assertNotFound();
    }

    public function test_replacement_does_not_delete_files_outside_avatar_directory(): void
    {
        $protectedPath = 'attachments/protected.jpg';

        Storage::disk('avatars')->put(
            $protectedPath,
            'Protected file'
        );

        $this->user->update([
            'avatar' => $protectedPath,
        ]);

        Sanctum::actingAs($this->user);

        $response = $this->post(
            '/api/profile/avatar',
            [
                'avatar' => UploadedFile::fake()->image('new.jpg'),
            ],
            ['Accept' => 'application/json']
        );

        $response->assertOk();

        Storage::disk('avatars')->assertExists($protectedPath);

        Storage::disk('avatars')->assertExists(
            $response->json('avatar')
        );
    }

    public function test_invalid_upload_preserves_existing_avatar(): void
    {
        $oldAvatar = $this->createAvatar($this->user);

        Sanctum::actingAs($this->user);

        $this->post(
            '/api/profile/avatar',
            [
                'avatar' => UploadedFile::fake()->create(
                    'document.pdf',
                    100,
                    'application/pdf'
                ),
            ],
            ['Accept' => 'application/json']
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');

        $this->assertDatabaseHas('users', [
            'id' => $this->user->id,
            'avatar' => $oldAvatar,
        ]);

        Storage::disk('avatars')->assertExists($oldAvatar);

        $this->assertCount(
            1,
            Storage::disk('avatars')->allFiles()
        );
    }

    // ==================================================
    // Upload validation
    // ==================================================

    public function test_avatar_upload_requires_file(): void
    {
        Sanctum::actingAs($this->user);

        $this->postJson(
            '/api/profile/avatar',
            []
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');
    }

    public function test_oversized_avatar_is_rejected(): void
    {
        Sanctum::actingAs($this->user);

        $this->post(
            '/api/profile/avatar',
            [
                'avatar' => UploadedFile::fake()
                    ->image('large.jpg')
                    ->size(2049),
            ],
            ['Accept' => 'application/json']
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');

        $this->assertEmpty(
            Storage::disk('avatars')->allFiles()
        );
    }

    public function test_avatar_with_excessive_dimensions_is_rejected(): void
    {
        Sanctum::actingAs($this->user);

        $this->post(
            '/api/profile/avatar',
            [
                'avatar' => UploadedFile::fake()->image(
                    'large.jpg',
                    4097,
                    100
                ),
            ],
            ['Accept' => 'application/json']
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');

        $this->assertEmpty(
            Storage::disk('avatars')->allFiles()
        );
    }

    public function test_svg_avatar_is_rejected(): void
    {
        Sanctum::actingAs($this->user);

        $file = UploadedFile::fake()->createWithContent(
            'avatar.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"></svg>'
        );

        $this->post(
            '/api/profile/avatar',
            ['avatar' => $file],
            ['Accept' => 'application/json']
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');

        $this->assertEmpty(
            Storage::disk('avatars')->allFiles()
        );
    }

    public function test_gif_avatar_is_rejected(): void
    {
        Sanctum::actingAs($this->user);

        $this->post(
            '/api/profile/avatar',
            [
                'avatar' => UploadedFile::fake()->image('avatar.gif'),
            ],
            ['Accept' => 'application/json']
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');

        $this->assertEmpty(
            Storage::disk('avatars')->allFiles()
        );
    }

    public function test_disguised_non_image_file_is_rejected(): void
    {
        Sanctum::actingAs($this->user);

        $file = UploadedFile::fake()->createWithContent(
            'avatar.jpg',
            '<html><body>Not an image</body></html>'
        );

        $this->post(
            '/api/profile/avatar',
            ['avatar' => $file],
            ['Accept' => 'application/json']
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');

        $this->assertEmpty(
            Storage::disk('avatars')->allFiles()
        );
    }
}
