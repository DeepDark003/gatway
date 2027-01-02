<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DecodeStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\PaymentAccount;
use App\Models\SmsDevice;
use App\Payments\AccountQrProcessor;
use App\Payments\Emv\Tlv;
use App\Payments\Exceptions\UnsupportedPayloadException;
use App\Payments\PaymentService;
use App\Payments\Providers\ProviderRegistry;
use App\Payments\Raast\Iban;
use App\Support\AccountLimits;
use App\Support\Audit;
use App\Support\Channels;
use App\Support\DataScope;
use App\Support\LocalTime;
use App\Telegram\TelegramNotifier;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PaymentAccountController extends Controller
{
    public function __construct(
        private readonly AccountQrProcessor $processor,
        private readonly ProviderRegistry $providers,
    ) {}

    public function index(Channels $channels): View
    {
        $todayPaid = fn ($query) => $query
            ->where('status', PaymentStatus::Paid->value)
            ->where('created_at', '>=', LocalTime::startOfDay());

        $scope = DataScope::current();

        return view('admin.accounts.index', [
            'accounts' => $scope->accounts(PaymentAccount::query())
                ->with(['merchant:id,name', 'creator:id,name'])
                ->withCount(['payments as paid_today' => $todayPaid])
                ->withSum(['payments as volume_today' => $todayPaid], 'amount')
                ->orderByDesc('is_active')
                ->orderBy('priority')
                ->orderBy('id')
                ->paginate(25),
            'usableCount' => $scope->accounts(PaymentAccount::query())->usable()->get()->filter->canAccept()->count(),
            'channels' => $channels->overview($scope->all() ? null : $scope->accounts(PaymentAccount::query())->get()),
            'pendingApproval' => $scope->accounts(PaymentAccount::query())->where('approval_status', 'pending')->count(),
        ]);
    }

    public function create(Request $request, Channels $channels): View
    {
        return view('admin.accounts.create', [
            'providers' => $this->providers->options(),
            'channels' => $channels->names(),
            'limits' => AccountLimits::for($request->user()),
        ]);
    }

    /**
     * Put a whole payment method (channel) into / out of maintenance.
     */
    public function channelMaintenance(Request $request, Channels $channels): RedirectResponse
    {
        $data = $request->validate([
            'channel' => ['required', 'string', 'max:50'],
            'on' => ['required', 'boolean'],
        ]);

        $on = $request->boolean('on');
        $was = $channels->inMaintenance($data['channel']);
        $channels->setMaintenance($data['channel'], $on);

        Audit::log($on ? 'channel.maintenance_on' : 'channel.maintenance_off', null, [], ['channel' => $data['channel']]);

        if ($was !== $on) {
            try {
                app(TelegramNotifier::class)->channelMaintenance($data['channel'], $on);
            } catch (\Throwable) {
                // Best-effort: notify linked merchants + staff.
            }
        }

        return back()->with('success', $on
            ? __('Channel ":channel" put in maintenance; its accounts will not receive new payments.', ['channel' => $data['channel']])
            : __('Channel ":channel" resumed.', ['channel' => $data['channel']]));
    }

    public function store(Request $request): RedirectResponse
    {
        $limits = AccountLimits::for($request->user());

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            // Limited staff must say which bank / wallet it is, so the
            // "one account per bank" limit can be checked.
            'channel' => [$limits->limited() ? 'required_without:bank_name' : 'nullable', 'nullable', 'string', 'max:50'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'daily_limit' => ['nullable', 'numeric', 'min:0'],
            'monthly_limit' => ['nullable', 'numeric', 'min:0'],
            ...$this->sourceRules(),
        ], [
            'channel.required_without' => __('Enter the bank / wallet (channel) of this account.'),
        ]);

        $channel = filled($data['channel'] ?? null) ? trim($data['channel']) : null;
        if ($channel === null && $limits->limited() && filled($data['bank_name'] ?? null)) {
            $channel = trim($data['bank_name']);
        }
        $needsApproval = $limits->reasonFor($channel);

        $account = new PaymentAccount([
            'name' => $data['name'],
            'channel' => $channel,
            'provider' => $data['provider'] ?? ProviderRegistry::AUTO,
            'priority' => $data['priority'] ?? 100,
            'daily_limit' => $data['daily_limit'] ?? null,
            'monthly_limit' => $data['monthly_limit'] ?? null,
        ]);
        $account->is_active = false;
        $account->decode_status = DecodeStatus::Pending;
        $account->created_by = $request->user()->id;
        $account->approval_status = $needsApproval ? 'pending' : 'approved';
        $account->approval_note = $needsApproval;

        $this->applySource($request, $account, $data);

        if (! $needsApproval && $account->isDecoded() && $request->boolean('activate')) {
            $account->forceFill(['is_active' => true])->save();
        }

        Audit::log('account.created', $account, [], [
            'name' => $account->name,
            'provider' => $account->provider,
            'method' => $data['method'],
            'decode_status' => $account->decode_status,
            'is_active' => $account->is_active,
            'approval_status' => $account->approval_status,
        ]);

        if ($needsApproval) {
            $contact = $request->user()->adminContact();

            return redirect()->route('admin.accounts.show', $account)->with('warning', $needsApproval.' '
                .__('The account was saved but needs admin approval before it can receive payments.')
                .($contact ? ' '.__('Contact :contact on Telegram.', ['contact' => '@'.$contact]) : ''));
        }

        return redirect()->route('admin.accounts.show', $account)->with(...$this->decodeFlash($account));
    }

    /**
     * Validation for the three ways to give the account its QR data.
     */
    private function sourceRules(): array
    {
        return [
            'method' => ['required', Rule::in(['image', 'text', 'iban'])],
            'provider' => ['nullable', Rule::in([ProviderRegistry::AUTO, ...array_keys($this->providers->options())])],
            'qr_image' => ['required_if:method,image', 'nullable', 'file', 'image', 'mimes:png,jpg,jpeg,gif,webp', 'max:4096'],
            'qr_text' => ['required_if:method,text', 'nullable', 'string', 'max:512'],
            'iban' => [
                'required_if:method,iban', 'nullable', 'string', 'max:40',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (! Iban::isValid(strtoupper(preg_replace('/[\s-]+/', '', (string) $value)))) {
                        $fail('This is not a valid Pakistani IBAN (24 characters, check digits must be correct).');
                    }
                },
            ],
            'bank_name' => ['nullable', 'string', 'max:25'],
        ];
    }

    private function applySource(Request $request, PaymentAccount $account, array $data): void
    {
        match ($data['method']) {
            'image' => $this->processor->process($account, $request->file('qr_image')),
            'text' => $this->processor->processText($account, $data['qr_text']),
            'iban' => $this->processor->processIban($account, $data['iban'], $data['bank_name'] ?? null),
        };
    }

    public function show(PaymentAccount $account, PaymentService $payments): View
    {
        $payments->expireLapsed();
        $provider = $account->isDecoded() ? $this->providers->make($account->provider) : null;

        return view('admin.accounts.show', [
            'account' => $account,
            'providers' => $this->providers->options(),
            'fields' => $provider?->describe($account->raw_payload) ?? [],
            'editable' => $provider?->editableFields() ?? [],
            'stats' => $account->stats(),
            'months' => $account->monthlyStats()->limit(12)->get(),
            'payments' => $account->payments()->with('merchant')->latest('id')->limit(15)->get(),
        ]);
    }

    /**
     * Edit decoded QR fields (e.g. the IBAN). Admin password required; only
     * fields the provider marks editable are accepted; the rebuilt payload is
     * re-verified before it is saved. Applies to new payments only.
     */
    public function updatePayload(Request $request, PaymentAccount $account): RedirectResponse
    {
        if (! $account->isDecoded()) {
            return back()->with('error', __('Only a decoded QR can be edited.'));
        }

        $editable = $this->providers->make($account->provider)->editableFields();
        $rules = ['password' => ['required', 'current_password']];
        foreach ($editable as $tag => $field) {
            $rules["fields.{$tag}"] = ['nullable', 'string', 'max:'.($field['max'] + 10)];
        }

        $data = $request->validate($rules, ['password.current_password' => 'Your admin password is incorrect.']);

        $items = $account->payload_template['items'] ?? [];
        $submitted = (array) $request->input('fields', []);
        $old = [];
        $changes = [];
        foreach (array_keys($editable) as $tag) {
            $tag = (string) $tag;

            // A field the form did not send is left alone (never read as "remove it").
            if (! array_key_exists($tag, $submitted)) {
                continue;
            }

            $current = (string) Tlv::find($items, $tag);
            $new = trim((string) ($data['fields'][$tag] ?? ''));

            if ($new !== $current) {
                $old[$tag] = $current === '' ? null : $current;
                $changes[$tag] = $new;
            }
        }

        if ($changes === []) {
            return back()->with('success', __('No changes to save.'));
        }

        try {
            $this->processor->edit($account, $changes);
        } catch (UnsupportedPayloadException $e) {
            return back()->withInput($request->except('password'))->with('error', __('Not saved: ').$e->getMessage());
        }

        // Values as saved (e.g. the IBAN normalised to upper case); null = field removed.
        $saved = $account->payload_template['items'];
        $new = [];
        foreach (array_keys($changes) as $tag) {
            $new[(string) $tag] = Tlv::find($saved, (string) $tag);
        }

        Audit::log('account.payload_edited', $account, $old, $new);

        return redirect()->to(route('admin.accounts.show', $account).'#decoded')
            ->with('success', __('Saved. The QR data was rebuilt, its checksum recalculated and verified. New payments use it; existing QR codes are unchanged.'));
    }

    public function edit(PaymentAccount $account, Channels $channels): View
    {
        return view('admin.accounts.edit', [
            'account' => $account,
            'channels' => $channels->names(),
            'devices' => DataScope::current()->devices(SmsDevice::query())->orderBy('name')->get(['id', 'name', 'is_active']),
            'qrModes' => $this->providers->qrModes($account->provider),
            'defaultQrMode' => $this->providers->defaultQrMode($account->provider),
        ]);
    }

    public function update(Request $request, PaymentAccount $account): RedirectResponse
    {
        $qrModes = array_keys($this->providers->qrModes($account->provider));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'channel' => ['nullable', 'string', 'max:50'],
            'priority' => ['required', 'integer', 'min:1', 'max:1000'],
            'daily_limit' => ['nullable', 'numeric', 'min:0'],
            'monthly_limit' => ['nullable', 'numeric', 'min:0'],
            'sms_device_id' => ['nullable', 'integer', function (string $attribute, mixed $value, Closure $fail) {
                if (! DataScope::current()->devices(SmsDevice::query())->whereKey($value)->exists()) {
                    $fail(__('Choose one of your SMS phones.'));
                }
            }],
            'qr_mode' => $qrModes === [] ? ['prohibited'] : ['nullable', 'string', Rule::in($qrModes)],
        ]);

        // Moving an account to another bank counts against the same limits.
        $newChannel = filled($data['channel'] ?? null) ? trim($data['channel']) : null;
        $limits = AccountLimits::for($request->user());
        if ($account->isApproved() && PaymentAccount::bankKey($newChannel) !== PaymentAccount::bankKey($account->channel)
            && $account->created_by === $request->user()->id
            && ($reason = $limits->reasonFor($newChannel, $account->id))) {
            $contact = $request->user()->adminContact();

            return back()->withInput()->withErrors(['channel' => $reason.' '.__('Ask an admin to approve it.')
                .($contact ? ' '.__('Contact :contact on Telegram.', ['contact' => '@'.$contact]) : '')]);
        }

        $account->fill([
            ...$data,
            'channel' => filled($data['channel'] ?? null) ? trim($data['channel']) : null,
            'daily_limit' => $data['daily_limit'] ?? null,
            'monthly_limit' => $data['monthly_limit'] ?? null,
            'sms_device_id' => $data['sms_device_id'] ?? null,
            'qr_mode' => $qrModes === [] ? $account->qr_mode : ($data['qr_mode'] ?? null),
        ])->save();

        Audit::log('account.updated', $account, ...Audit::changes($account));

        return redirect()->route('admin.accounts.show', $account)->with('success', __('Account updated.'));
    }

    public function maintenance(PaymentAccount $account): RedirectResponse
    {
        $account->forceFill(['maintenance' => ! $account->maintenance])->save();
        Audit::log($account->maintenance ? 'account.maintenance_on' : 'account.maintenance_off', $account);

        return back()->with('success', $account->maintenance
            ? __('Account put in maintenance; it will not receive new payments.')
            : __('Account taken out of maintenance.'));
    }

    public function destroy(PaymentAccount $account): RedirectResponse
    {
        // Soft delete: it leaves routing and the lists, but past payments keep
        // their link so transaction history stays intact. It gives its QR up,
        // so the same wallet can be added again later.
        $account->forceFill(['is_active' => false, 'payload_hash' => null])->save();
        $account->delete();
        Audit::log('account.deleted', $account, [], ['name' => $account->name]);

        return redirect()->route('admin.accounts.index')->with('success', __('Account ":name" deleted. Its past transactions are kept.', ['name' => $account->name]));
    }

    public function uploadQr(Request $request, PaymentAccount $account): RedirectResponse
    {
        $data = $request->validate($this->sourceRules());

        $wasActive = $account->is_active;
        $account->provider = $data['provider'] ?? ProviderRegistry::AUTO;
        $this->applySource($request, $account, $data);

        Audit::log('account.qr_uploaded', $account, ['is_active' => $wasActive], [
            'provider' => $account->provider,
            'method' => $data['method'],
            'decode_status' => $account->decode_status,
            'is_active' => $account->is_active,
        ]);

        return redirect()->route('admin.accounts.show', $account)->with(...$this->decodeFlash($account));
    }

    public function toggle(PaymentAccount $account): RedirectResponse
    {
        if (! $account->is_active && ! $account->isApproved()) {
            return back()->with('error', __('This account is waiting for admin approval.'));
        }

        if (! $account->is_active && ! $account->isDecoded()) {
            return back()->with('error', __('Only accounts with a successfully decoded QR can be activated.'));
        }

        $account->forceFill(['is_active' => ! $account->is_active])->save();
        Audit::log($account->is_active ? 'account.enabled' : 'account.disabled', $account);

        return back()->with('success', $account->is_active ? __('Account enabled.') : __('Account disabled.'));
    }

    /**
     * Admin authority: let an account that went over a limit (or repeats a
     * bank) receive payments. It is switched on when its QR is verified.
     */
    public function approve(Request $request, PaymentAccount $account): RedirectResponse
    {
        if ($account->isApproved()) {
            return back()->with('error', __('This account is already approved.'));
        }

        $account->forceFill([
            'approval_status' => 'approved',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'is_active' => $account->isDecoded(),
        ])->save();

        Audit::log('account.approved', $account, ['approval_status' => 'pending'], ['approval_status' => 'approved', 'is_active' => $account->is_active]);

        return back()->with('success', __('Account ":name" approved.', ['name' => $account->name]));
    }

    public function reject(Request $request, PaymentAccount $account): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);

        if ($account->isApproved()) {
            return back()->with('error', __('This account is already approved.'));
        }

        $account->forceFill([
            'approval_status' => 'rejected',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'approval_note' => $data['note'] ?? $account->approval_note,
            'is_active' => false,
        ])->save();

        Audit::log('account.rejected', $account, ['approval_status' => 'pending'], ['approval_status' => 'rejected']);

        return back()->with('success', __('Account ":name" rejected.', ['name' => $account->name]));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function decodeFlash(PaymentAccount $account): array
    {
        return match ($account->decode_status) {
            DecodeStatus::Decoded => ['success', 'QR decoded and verified. Payload template saved.'],
            DecodeStatus::Unsupported => ['error', 'QR read, but the payload was rejected: '.$account->decode_error],
            default => ['error', 'QR could not be decoded: '.$account->decode_error],
        };
    }
}
