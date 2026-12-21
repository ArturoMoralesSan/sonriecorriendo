<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Datos SEO de una página pública (título, descripción, imagen).
 * Se envían como prop "seo" y se pintan en app.blade.php.
 */
class Seo
{
    public const DEFAULT_DESCRIPTION = 'Carreras, rutas, clubes y tienda para corredores. Inscríbete a los próximos eventos de Sonríe Corriendo.';

    /**
     * @return array<string, string|null>
     */
    public static function make(
        ?string $title = null,
        ?string $description = null,
        ?string $image = null,
        string $type = 'website',
    ): array {
        return [
            'title' => $title ? Str::limit(trim($title), 60, '') : null,
            'description' => self::text($description) ?: self::DEFAULT_DESCRIPTION,
            'image' => self::image($image),
            'type' => $type,
            'url' => url()->current(),
        ];
    }

    /** Quita HTML y saltos de línea, y recorta a ~160 caracteres. */
    private static function text(?string $text): string
    {
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return Str::limit(trim((string) preg_replace('/\s+/u', ' ', $text)), 160);
    }

    /** Convierte la ruta guardada en el disco "public" a una URL absoluta. */
    private static function image(?string $path): string
    {
        if (blank($path)) {
            return url('/android-chrome-512x512.png');
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        return url('/storage/'.ltrim($path, '/'));
    }
}
