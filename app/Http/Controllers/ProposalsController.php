<?php

namespace App\Http\Controllers;

use App\Support\RoleShowcase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public roles page (/proposals). Shown only while the Super Admin has it
 * switched on, with just the roles they picked; never indexed.
 */
class ProposalsController extends Controller
{
    public const NO_INDEX = 'noindex, nofollow, noarchive, nosnippet, noimageindex';

    public function __invoke(): Response
    {
        abort_unless(RoleShowcase::enabled(), 404);

        return self::render(preview: false);
    }

    public static function render(bool $preview): Response
    {
        return response()
            ->view('proposals.show', [
                'cards' => RoleShowcase::shownCards(),
                'showLimits' => RoleShowcase::showLimits(),
                'preview' => $preview,
                'live' => RoleShowcase::enabled(),
            ])
            ->header('X-Robots-Tag', self::NO_INDEX)
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store, private');
    }
}
