<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\TelegramCampaign;
use App\Models\User;
use App\Support\Audit;
use App\Support\Settings;
use App\Telegram\TelegramClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Marketing / announcement messages to linked merchants or staff, plus the
 * schedule of the automatic status reports (permission telegram.broadcast).
 */
class TelegramCampaignController extends Controller
{
    public function __construct(
        private readonly TelegramClient $client,
        private readonly Settings $settings,
    ) {}

    public function index(): View
    {
        return view('admin.telegram.campaigns', [
            'campaigns' => TelegramCampaign::query()->with('creator:id,name')->latest('id')->paginate(20),
            'merchants' => Merchant::query()->whereNotNull('telegram_chat_id')->orderBy('name')->get(['id', 'name', 'merchant_code', 'is_active']),
            'staffCount' => User::query()->whereNotNull('telegram_chat_id')->where('is_active', true)->count(),
            'configured' => $this->client->configured(),
            'reportsEnabled' => (bool) $this->settings->get('telegram.reports_enabled'),
            'reportsEvery' => (int) $this->settings->get('telegram.reports_every_hours'),
            'reportsLastRun' => $this->settings->get('telegram.reports_last_run'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:3500'],
            'audience' => ['required', Rule::in(array_keys(TelegramCampaign::AUDIENCES))],
            'merchant_ids' => ['required_if:audience,selected', 'nullable', 'array'],
            'merchant_ids.*' => ['integer'],
        ]);

        if (! $this->client->configured()) {
            return back()->withInput()->with('error', __('The Telegram bot is not set up yet (Settings → Telegram).'));
        }

        $chats = $this->recipients($data['audience'], $data['merchant_ids'] ?? []);
        if ($chats->isEmpty()) {
            return back()->withInput()->with('error', __('Nobody to send to: no linked Telegram chat in this audience.'));
        }

        // Plain text from staff: escape it, keep line breaks.
        $text = e(trim($data['message']));
        $sent = 0;
        foreach ($chats as $chat) {
            if ($this->client->sendMessage($chat, $text)) {
                $sent++;
            }
        }

        $campaign = TelegramCampaign::query()->create([
            'message' => trim($data['message']),
            'audience' => $data['audience'],
            'target_ids' => $data['audience'] === 'selected' ? array_values(array_map('intval', $data['merchant_ids'] ?? [])) : null,
            'recipients' => $chats->count(),
            'sent' => $sent,
            'failed' => $chats->count() - $sent,
            'created_by' => $request->user()->id,
        ]);

        Audit::log('telegram.campaign_sent', $campaign, [], ['audience' => $campaign->audience, 'recipients' => $campaign->recipients, 'sent' => $sent]);

        return redirect()->route('admin.telegram.campaigns')
            ->with($sent > 0 ? 'success' : 'error', __('Campaign sent to :sent of :total chat(s).', ['sent' => $sent, 'total' => $chats->count()]));
    }

    public function schedule(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reports_enabled' => ['required', 'boolean'],
            'reports_every_hours' => ['required', 'integer', Rule::in([1, 2, 3, 4, 6, 8, 12, 24])],
        ]);

        $values = [
            'telegram.reports_enabled' => $request->boolean('reports_enabled'),
            'telegram.reports_every_hours' => (int) $data['reports_every_hours'],
        ];
        $this->settings->set($values);
        Audit::log('settings.updated', null, [], $values);

        return redirect()->route('admin.telegram.campaigns')->with('success', __('Status report schedule saved.'));
    }

    /** @return Collection<int, string> unique chat ids */
    private function recipients(string $audience, array $merchantIds): Collection
    {
        $query = match ($audience) {
            'staff' => User::query()->where('is_active', true),
            'active_merchants' => Merchant::query()->where('is_active', true),
            'selected' => Merchant::query()->whereIn('id', array_map('intval', $merchantIds)),
            default => Merchant::query(),
        };

        return $query->whereNotNull('telegram_chat_id')->pluck('telegram_chat_id')
            ->map(fn ($id) => (string) $id)->filter()->unique()->values();
    }
}
