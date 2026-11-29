<?php

namespace App\Http\Controllers;

use App\Models\Scopes\TenantScope;
use App\Models\Service;
use App\Models\Team;
use Illuminate\Http\Response;

/**
 * Search engine files (Belivya phase 3): robots.txt pointing at the
 * sitemap, and a sitemap listing the marketing pages plus every clinic
 * page that can actually take bookings.
 */
class SeoController extends Controller
{
    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            // Personal links and authenticated areas are never indexed.
            'Disallow: /manage/',
            'Disallow: /settings/',
            'Disallow: /login',
            'Disallow: /register',
            '',
            'Sitemap: '.route('sitemap'),
        ];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(): Response
    {
        $bookableTeamIds = Service::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('is_active', true)
            ->distinct()
            ->pluck('team_id');

        $clinics = Team::query()
            ->where('is_demo', false)
            ->whereIn('id', $bookableTeamIds)
            ->orderBy('id')
            ->get(['id', 'slug', 'updated_at']);

        $urls = collect(['home', 'pricing', 'docs', 'privacy', 'imprint'])
            ->map(fn (string $route): array => ['loc' => route($route), 'lastmod' => null, 'priority' => $route === 'home' ? '1.0' : '0.5'])
            ->merge($clinics->map(fn (Team $team): array => [
                'loc' => route('booking.show', ['tenant' => $team->slug]),
                'lastmod' => $team->updated_at?->toAtomString(),
                'priority' => '0.8',
            ]));

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($urls as $url) {
            $xml .= '  <url><loc>'.e($url['loc']).'</loc>'
                .($url['lastmod'] ? '<lastmod>'.e($url['lastmod']).'</lastmod>' : '')
                .'<priority>'.$url['priority'].'</priority></url>'."\n";
        }

        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
