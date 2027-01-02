<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ProposalsController;
use App\Support\Audit;
use App\Support\RoleShowcase;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Super Admin: the public roles page (/proposals) — its link, whether it is
 * live, and which roles it shows.
 */
class RoleShowcaseController extends Controller
{
    public function edit(): View
    {
        return view('admin.roles.showcase', [
            'cards' => RoleShowcase::allCards(),
            'shown' => RoleShowcase::shownKeys(),
            'enabled' => RoleShowcase::enabled(),
            'showLimits' => RoleShowcase::showLimits(),
            'url' => route('proposals'),
        ]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $keys = array_column(RoleShowcase::allCards(), 'key');
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'show_limits' => ['required', 'boolean'],
            'roles' => ['nullable', 'array'],
            'roles.*' => [Rule::in($keys)],
        ]);

        $before = [
            'proposals.enabled' => RoleShowcase::enabled(),
            'proposals.roles' => RoleShowcase::shownKeys(),
            'proposals.show_limits' => RoleShowcase::showLimits(),
        ];
        // Keep the page order (Super Admin, then roles as listed).
        $after = [
            'proposals.enabled' => $request->boolean('enabled'),
            'proposals.roles' => array_values(array_intersect($keys, array_map('strval', $data['roles'] ?? []))),
            'proposals.show_limits' => $request->boolean('show_limits'),
        ];

        $settings->set($after);
        Audit::log('proposals.updated', null, $before, $after);

        return redirect()->route('admin.proposals.edit')->with('success', $after['proposals.enabled']
            ? __('Saved. The public roles page is live.')
            : __('Saved. The public roles page is off.'));
    }

    /** The page as visitors see it, even while it is off. */
    public function preview(): Response
    {
        return ProposalsController::render(preview: true);
    }
}
