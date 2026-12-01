<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AboutPage;
use App\Support\ImageListSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Edición de la página pública "Acerca" (/acerca).
 */
class AboutPageController extends Controller
{
    public function edit(): Response
    {
        $page = AboutPage::current()->load('images');

        return Inertia::render('admin/about/Edit', [
            'page' => $page,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        // Mismos nombres de campo que el paso "Historia" de las carreras
        // para reutilizar el formulario (AboutStep.vue).
        $validated = $request->validate([
            'about_title' => ['nullable', 'string', 'max:255'],
            'about_text' => ['nullable', 'string', 'max:20000'],
            'about_hashtag' => ['nullable', 'string', 'max:100'],
            ...ImageListSync::rules('about_images'),
        ], [
            'about_images.*.file.image' => 'Cada archivo debe ser una imagen.',
            'about_images.*.file.mimes' => 'Las fotos deben ser JPG, PNG o WEBP.',
            'about_images.*.file.max' => 'Cada foto puede pesar como máximo 10 MB.',
        ]);

        $page = AboutPage::current();

        DB::transaction(function () use ($page, $validated, $request) {
            $page->update([
                'title' => $validated['about_title'] ?? null,
                'text' => $validated['about_text'] ?? null,
                'hashtag' => $validated['about_hashtag'] ?? null,
            ]);

            ImageListSync::sync(
                $page->images(),
                $request,
                'about_images',
                'about',
            );
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'La página Acerca se actualizó correctamente.',
        ]);

        return to_route('admin.about.edit');
    }
}
