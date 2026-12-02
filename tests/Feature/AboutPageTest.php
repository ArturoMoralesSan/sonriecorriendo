<?php

namespace Tests\Feature;

use App\Models\AboutPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AboutPageTest extends TestCase
{
    use RefreshDatabase;

    private function editor(): User
    {
        Permission::findOrCreate('about.edit', 'web');

        $user = User::factory()->create(['username' => 'editor-acerca']);
        $user->givePermissionTo('about.edit');

        return $user;
    }

    public function test_inicio_funciona_sin_contenido_de_acerca(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Welcome')
                ->where('about.text', null)
                ->has('about.images', 0));
    }

    public function test_acerca_lleva_a_la_seccion_de_inicio(): void
    {
        $this->get('/acerca')->assertRedirect('/#nosotros');
    }

    public function test_editor_guarda_texto_y_fotos(): void
    {
        Storage::fake('public');
        $user = $this->editor();

        $this->actingAs($user)
            ->put('/admin/about', [
                'about_title' => '¿Quiénes somos?',
                'about_text' => 'Nacimos en Durango.',
                'about_hashtag' => '#SonríeCorriendo',
                'about_images' => [
                    ['file' => UploadedFile::fake()->image('a.jpg'), 'sort_order' => 0],
                    ['file' => UploadedFile::fake()->image('b.jpg'), 'sort_order' => 1],
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/about');

        $page = AboutPage::current();
        $this->assertSame('Nacimos en Durango.', $page->text);
        $this->assertCount(2, $page->images);
        Storage::disk('public')->assertExists($page->images[0]->image);

        // Quitar la primera foto conserva la segunda.
        $second = $page->images[1];

        $this->actingAs($user)
            ->put('/admin/about', [
                'about_text' => 'Nacimos en Durango.',
                'about_images' => [['id' => $second->id, 'sort_order' => 0]],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame([$second->id], $page->images()->pluck('id')->all());

        $this->get('/')
            ->assertInertia(fn ($inertia) => $inertia
                ->where('about.text', 'Nacimos en Durango.')
                ->has('about.images', 1));
    }

    public function test_sin_permiso_no_puede_editar(): void
    {
        Permission::findOrCreate('about.edit', 'web');
        $user = User::factory()->create(['username' => 'sin-permiso']);

        $this->actingAs($user)->get('/admin/about')->assertForbidden();
        $this->actingAs($user)->put('/admin/about', ['about_text' => 'x'])->assertForbidden();
    }

    public function test_rechaza_archivos_que_no_son_imagen(): void
    {
        $this->actingAs($this->editor())
            ->put('/admin/about', [
                'about_images' => [
                    ['file' => UploadedFile::fake()->create('doc.pdf', 5, 'application/pdf')],
                ],
            ])
            ->assertSessionHasErrors('about_images.0.file');
    }
}
