<?php

namespace App\Support\Traffic;

use DateTimeZone;
use Throwable;

/**
 * Convierte los datos crudos de una visita (ruta, referer, user-agent,
 * zona horaria) en etiquetas legibles para el reporte de tráfico.
 *
 * Todo se resuelve localmente: no consulta servicios externos ni usa la IP.
 */
class VisitClassifier
{
    /** Secciones del sitio por el primer segmento de la URL. */
    private const SECTIONS = [
        '' => 'Inicio',
        'carreras' => 'Carreras',
        'descuentos' => 'Descuentos',
        'galeria' => 'Galería',
        'tienda' => 'Tienda',
        'productos' => 'Tienda',
        'clubes' => 'Clubes',
        'acerca' => 'Acerca',
        'rutas' => 'Rutas',
        'carrito' => 'Carrito',
        'ventas' => 'Compras',
        'pedidos' => 'Compras',
    ];

    /** Dominio (sin www.) => [nombre, tipo]. */
    private const REFERRERS = [
        'google' => ['Google', 'buscador'],
        'bing.com' => ['Bing', 'buscador'],
        'yahoo.com' => ['Yahoo', 'buscador'],
        'duckduckgo.com' => ['DuckDuckGo', 'buscador'],
        'ecosia.org' => ['Ecosia', 'buscador'],
        'yandex' => ['Yandex', 'buscador'],
        'facebook.com' => ['Facebook', 'redes'],
        'fb.com' => ['Facebook', 'redes'],
        'fb.me' => ['Facebook', 'redes'],
        'messenger.com' => ['Facebook', 'redes'],
        'instagram.com' => ['Instagram', 'redes'],
        't.co' => ['X (Twitter)', 'redes'],
        'twitter.com' => ['X (Twitter)', 'redes'],
        'x.com' => ['X (Twitter)', 'redes'],
        'tiktok.com' => ['TikTok', 'redes'],
        'youtube.com' => ['YouTube', 'redes'],
        'youtu.be' => ['YouTube', 'redes'],
        'linkedin.com' => ['LinkedIn', 'redes'],
        'lnkd.in' => ['LinkedIn', 'redes'],
        'whatsapp.com' => ['WhatsApp', 'redes'],
        'wa.me' => ['WhatsApp', 'redes'],
        't.me' => ['Telegram', 'redes'],
        'telegram.org' => ['Telegram', 'redes'],
        'pinterest.com' => ['Pinterest', 'redes'],
        'threads.net' => ['Threads', 'redes'],
        'strava.com' => ['Strava', 'redes'],
    ];

    /** Apps de Android que llegan como "android-app://paquete". */
    private const ANDROID_APPS = [
        'com.google.android.gm' => ['Gmail', 'correo'],
        'com.google.android.googlequicksearchbox' => ['Google', 'buscador'],
        'com.whatsapp' => ['WhatsApp', 'redes'],
        'com.whatsapp.w4b' => ['WhatsApp', 'redes'],
        'com.instagram.android' => ['Instagram', 'redes'],
        'com.facebook.katana' => ['Facebook', 'redes'],
        'com.facebook.orca' => ['Facebook', 'redes'],
        'com.zhiliaoapp.musically' => ['TikTok', 'redes'],
        'org.telegram.messenger' => ['Telegram', 'redes'],
        'com.google.android.youtube' => ['YouTube', 'redes'],
        'com.linkedin.android' => ['LinkedIn', 'redes'],
    ];

    /** Alias comunes en utm_source. */
    private const UTM_ALIASES = [
        'ig' => 'instagram.com',
        'instagram' => 'instagram.com',
        'fb' => 'facebook.com',
        'facebook' => 'facebook.com',
        'wa' => 'whatsapp.com',
        'whatsapp' => 'whatsapp.com',
        'tiktok' => 'tiktok.com',
        'youtube' => 'youtube.com',
        'google' => 'google',
        'twitter' => 'x.com',
        'x' => 'x.com',
        'telegram' => 't.me',
        'strava' => 'strava.com',
    ];

    /**
     * Zonas horarias de México => región aproximada. El navegador
     * informa la zona que tiene configurada el dispositivo, así que es
     * una región, no un estado exacto.
     */
    private const MEXICO_REGIONS = [
        'America/Mexico_City' => 'Centro del país',
        'America/Monterrey' => 'Noreste (NL, Coahuila, Tamaulipas)',
        'America/Matamoros' => 'Tamaulipas (frontera)',
        'America/Chihuahua' => 'Chihuahua',
        'America/Ciudad_Juarez' => 'Chihuahua (Cd. Juárez)',
        'America/Ojinaga' => 'Chihuahua (Ojinaga)',
        'America/Hermosillo' => 'Sonora',
        'America/Mazatlan' => 'Pacífico (Sinaloa, Nayarit, BCS)',
        'America/Bahia_Banderas' => 'Nayarit (Bahía de Banderas)',
        'America/Tijuana' => 'Baja California',
        'America/Ensenada' => 'Baja California',
        'America/Santa_Isabel' => 'Baja California',
        'America/Cancun' => 'Quintana Roo',
        'America/Merida' => 'Yucatán y Campeche',
    ];

    private const BOT_PATTERN = '/bot|crawl|spider|slurp|headless|lighthouse|pagespeed|preview|facebookexternalhit|whatsapp\/|python|curl|wget|httpclient|phantom|selenium|puppeteer|playwright/i';

    public function isBot(string $userAgent): bool
    {
        return $userAgent === '' || preg_match(self::BOT_PATTERN, $userAgent) === 1;
    }

    public function section(string $path): string
    {
        $first = explode('/', trim($path, '/'))[0] ?? '';

        return self::SECTIONS[$first] ?? 'Otra';
    }

    /**
     * Origen de la visita.
     *
     * @return array{source: string, type: string, host: string|null}
     */
    public function source(?string $referrer, ?string $utmSource, string $userAgent, string $ownHost): array
    {
        if ($utmSource !== null && $utmSource !== '') {
            $key = self::UTM_ALIASES[strtolower($utmSource)] ?? null;
            $match = $key ? $this->matchHost($key) : null;

            return [
                'source' => $match[0] ?? ucfirst(strtolower($utmSource)),
                'type' => $match[1] ?? 'campaña',
                'host' => $this->host($referrer),
            ];
        }

        if ($referrer !== null && str_starts_with($referrer, 'android-app://')) {
            $package = explode('/', substr($referrer, strlen('android-app://')))[0];
            $app = self::ANDROID_APPS[$package] ?? ['App de Android', 'otro'];

            return ['source' => $app[0], 'type' => $app[1], 'host' => $package];
        }

        $host = $this->host($referrer);

        if ($host !== null && $host !== $this->stripHost($ownHost)) {
            $match = $this->matchHost($host);

            return [
                'source' => $match[0] ?? $host,
                'type' => $match[1] ?? 'sitio',
                'host' => $host,
            ];
        }

        // Sin referer: los navegadores internos de algunas apps se delatan en el user-agent.
        if (preg_match('/Instagram/i', $userAgent)) {
            return ['source' => 'Instagram', 'type' => 'redes', 'host' => null];
        }

        if (preg_match('/FBAN|FBAV|FB_IAB|FBIOS/i', $userAgent)) {
            return ['source' => 'Facebook', 'type' => 'redes', 'host' => null];
        }

        if (preg_match('/musical_ly|TikTok|BytedanceWebview/i', $userAgent)) {
            return ['source' => 'TikTok', 'type' => 'redes', 'host' => null];
        }

        return ['source' => 'Directo', 'type' => 'directo', 'host' => null];
    }

    /**
     * @return array{device: string, browser: string, os: string}
     */
    public function userAgent(string $userAgent, bool $touch = false): array
    {
        $isMac = str_contains($userAgent, 'Macintosh');

        $device = match (true) {
            (bool) preg_match('/iPad|Tablet|PlayBook|Silk/i', $userAgent),
            (bool) preg_match('/Android/i', $userAgent) && ! preg_match('/Mobile/i', $userAgent),
            $isMac && $touch => 'Tablet',
            (bool) preg_match('/Mobi|iPhone|iPod|Android|Windows Phone/i', $userAgent) => 'Celular',
            default => 'Computadora',
        };

        $browser = match (true) {
            (bool) preg_match('/Instagram/i', $userAgent) => 'Instagram (app)',
            (bool) preg_match('/FBAN|FBAV|FB_IAB|FBIOS/i', $userAgent) => 'Facebook (app)',
            (bool) preg_match('/musical_ly|TikTok|BytedanceWebview/i', $userAgent) => 'TikTok (app)',
            (bool) preg_match('/Edg(e|A|iOS)?\//', $userAgent) => 'Edge',
            (bool) preg_match('/OPR\/|Opera|OPT\//', $userAgent) => 'Opera',
            (bool) preg_match('/SamsungBrowser/', $userAgent) => 'Samsung Internet',
            (bool) preg_match('/MiuiBrowser|XiaoMi/i', $userAgent) => 'Xiaomi',
            (bool) preg_match('/HuaweiBrowser/i', $userAgent) => 'Huawei',
            (bool) preg_match('/YaBrowser/', $userAgent) => 'Yandex',
            (bool) preg_match('/FxiOS|Firefox/', $userAgent) => 'Firefox',
            (bool) preg_match('/CriOS|Chrome|Chromium/', $userAgent) => 'Chrome',
            (bool) preg_match('/Safari/', $userAgent) => 'Safari',
            default => 'Otro',
        };

        $os = match (true) {
            (bool) preg_match('/Windows/', $userAgent) => 'Windows',
            (bool) preg_match('/iPhone|iPod/', $userAgent) => 'iOS',
            (bool) preg_match('/iPad/', $userAgent), $isMac && $touch => 'iPadOS',
            (bool) preg_match('/Android/', $userAgent) => 'Android',
            $isMac => 'macOS',
            (bool) preg_match('/CrOS/', $userAgent) => 'ChromeOS',
            (bool) preg_match('/Linux/', $userAgent) => 'Linux',
            default => 'Otro',
        };

        return compact('device', 'browser', 'os');
    }

    /**
     * País y región aproximados según la zona horaria del navegador.
     *
     * @return array{country_code: string|null, region: string|null}
     */
    public function location(?string $timezone): array
    {
        if ($timezone === null || $timezone === '') {
            return ['country_code' => null, 'region' => null];
        }

        try {
            $code = (new DateTimeZone($timezone))->getLocation()['country_code'] ?? null;
        } catch (Throwable) {
            return ['country_code' => null, 'region' => null];
        }

        $code = is_string($code) && preg_match('/^[A-Z]{2}$/', $code) ? $code : null;

        $region = self::MEXICO_REGIONS[$timezone]
            ?? str_replace('_', ' ', last(explode('/', $timezone)));

        return ['country_code' => $code, 'region' => $code ? $region : null];
    }

    /** Nombre del país en español a partir del código ISO. */
    public static function countryName(?string $code): string
    {
        if ($code === null) {
            return 'Desconocido';
        }

        if (class_exists(\Locale::class)) {
            $name = \Locale::getDisplayRegion('-'.$code, 'es');

            if ($name !== '' && $name !== $code) {
                return $name;
            }
        }

        return match ($code) {
            'MX' => 'México',
            'US' => 'Estados Unidos',
            'CA' => 'Canadá',
            'ES' => 'España',
            'GT' => 'Guatemala',
            'CO' => 'Colombia',
            'AR' => 'Argentina',
            'CL' => 'Chile',
            'PE' => 'Perú',
            default => $code,
        };
    }

    private function host(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $this->stripHost($host) : null;
    }

    private function stripHost(string $host): string
    {
        return (string) preg_replace('/^(www\d?|m|l|lm|mobile)\./i', '', strtolower($host));
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function matchHost(string $host): ?array
    {
        foreach (self::REFERRERS as $domain => $info) {
            // "google" sin TLD cubre google.com, google.com.mx, etc.
            $matches = str_contains($domain, '.')
                ? ($host === $domain || str_ends_with($host, '.'.$domain))
                : preg_match('/(^|\.)'.preg_quote($domain, '/').'\.[a-z.]+$/', $host) === 1 || $host === $domain;

            if ($matches) {
                return $info;
            }
        }

        return null;
    }
}
