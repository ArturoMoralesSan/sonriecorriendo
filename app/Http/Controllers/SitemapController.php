<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\Product;
use App\Models\Race;
use App\Models\RaceGallery;
use App\Models\Route;
use Illuminate\Http\Response;

/**
 * sitemap.xml generado al vuelo con lo publicado en la base de datos.
 */
class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $urls = collect([
            ['loc' => url('/')],
            ['loc' => route('races.index')],
            ['loc' => route('gallery.index')],
            ['loc' => route('shop.index')],
            ['loc' => route('clubs.index')],
            ['loc' => route('routes.index')],
            ['loc' => route('discounts.page')],
        ]);

        Race::query()
            ->whereIn('status', ['published', 'registration_open', 'registration_closed', 'finished'])
            ->get(['id', 'slug', 'updated_at'])
            ->each(fn (Race $race) => $urls->push([
                'loc' => route('races.show', $race->slug),
                'lastmod' => $race->updated_at,
            ]));

        Race::query()
            ->whereIn('status', ['published', 'registration_open', 'finished'])
            ->whereIn('id', RaceGallery::query()->where('is_active', true)->select('race_id'))
            ->get(['id', 'slug', 'updated_at'])
            ->each(fn (Race $race) => $urls->push([
                'loc' => route('gallery.show', $race->slug),
                'lastmod' => $race->updated_at,
            ]));

        Product::query()
            ->where('is_active', true)
            ->get(['id', 'slug', 'updated_at'])
            ->each(fn (Product $product) => $urls->push([
                'loc' => route('products.show', $product->slug),
                'lastmod' => $product->updated_at,
            ]));

        Club::query()
            ->where('is_active', true)
            ->get(['id', 'slug', 'updated_at'])
            ->each(fn (Club $club) => $urls->push([
                'loc' => route('clubs.show', $club->slug),
                'lastmod' => $club->updated_at,
            ]));

        Route::query()
            ->where('is_active', true)
            ->get()
            ->each(fn (Route $item) => $urls->push([
                'loc' => route('routes.show', $item),
                'lastmod' => $item->updated_at,
            ]));

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($urls as $url) {
            $xml .= '  <url><loc>'.e($url['loc']).'</loc>'
                .(isset($url['lastmod']) && $url['lastmod'] ? '<lastmod>'.$url['lastmod']->toAtomString().'</lastmod>' : '')
                ."</url>\n";
        }

        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
