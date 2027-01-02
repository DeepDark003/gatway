<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\SmsDevice;
use App\Models\SmsMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

/**
 * Many customers paying into the same account at the same time: every SMS
 * must verify only the order of the person who paid, and never a second one.
 */
class SmsRushHourTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    private Merchant $merchant;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        config(['gateway.allow_private_callbacks' => true]);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('ok', 200)]);

        // One merchant and ONE collection account, like a small live setup.
        [$this->merchant, $this->secret] = $this->makeMerchant();
        $this->makeAccount();
    }

    private function deviceKey(string $name = 'easypaisa phone'): string
    {
        $device = new SmsDevice(['name' => $name, 'is_active' => true]);
        $key = $device->issueKey();
        $device->save();

        return $key;
    }

    private function order(string $orderId, string $amount, string $phone): Payment
    {
        $this->createPayment($this->merchant, $this->secret, [
            'order_id' => $orderId, 'amount' => $amount, 'callback_url' => 'https://shop.example.com/cb',
        ])->assertCreated();

        $payment = Payment::query()->where('order_id', $orderId)->firstOrFail();
        $payment->forceFill(['claimed_phone' => $phone])->save();

        return $payment;
    }

    private function sms(string $key, string $body, ?string $messageId = null)
    {
        return $this->withToken($key)->postJson('/api/v1/sms', [
            'message_id' => $messageId ?? Str::uuid()->toString(),
            'sender' => 'easypaisa',
            'body' => $body,
            'received_at' => now()->getTimestampMs(),
        ]);
    }

    public function test_ten_customers_paying_at_once_each_verify_only_their_own_order(): void
    {
        $key = $this->deviceKey();

        // Ten open orders at the same moment. Four of them are Rs 1,000.
        $orders = [
            'A' => ['500.00', '03001110001'],
            'B' => ['750.00', '03112220002'],
            'C' => ['1000.00', '03213330003'],
            'D' => ['1000.00', '03314440004'],
            'E' => ['1000.00', '03415550005'],
            'F' => ['1000.00', '03456660006'],
            'G' => ['1200.00', '03007770007'],
            'H' => ['1500.00', '03118880008'],
            'I' => ['2000.00', '03219990009'],
            'J' => ['2500.00', '03331230010'],
        ];
        $payments = [];
        foreach ($orders as $id => [$amount, $phone]) {
            $payments[$id] = $this->order($id, $amount, $phone);
        }

        // The bank SMS, arriving in a random order. Unique amounts are often
        // paid from another number; the Rs 1,000 payers are told apart by the
        // (full or masked) number in the SMS.
        $incoming = [
            'A' => 'Rs 500.00 received from 03459876543 Someone. TID A1001.',
            'B' => 'Rs 750.00 received from 03001112222 Other. TID B1002.',
            'C' => 'Rs 1,000.00 received from 0321-3330003 C. TID C1003.',
            'D' => 'Rs 1,000.00 received from 0331***0004. TID D1004.',
            'E' => 'Rs 1,000.00 received from 03415550005 E. TID E1005.',
            'F' => 'Rs 1,000.00 received from 03XX-XXX0006. TID F1006.',
            'G' => 'Rs 1,200.00 received from 03007770007 G. TID G1007.',
            'H' => 'Rs 1,500.00 received from 03118880008 H. TID H1008.',
            'I' => 'Rs 2,000.00 received from 03219990009 I. TID I1009.',
            'J' => 'Rs 2,500.00 received from 03331230010 J. TID J1010.',
        ];
        $keys = array_keys($incoming);
        shuffle($keys);

        foreach ($keys as $id) {
            $this->sms($key, $incoming[$id])->assertCreated()->assertJsonPath('auto_verified', true);
        }

        foreach ($payments as $id => $payment) {
            $payment->refresh();
            $this->assertSame(PaymentStatus::Paid, $payment->status, "order {$id} should be paid");
            $this->assertSame($id.(1000 + ord($id) - 64), $payment->verification_reference, "order {$id} got someone else's payment");
        }

        // Ten SMS, ten different orders: nobody was paid twice.
        $this->assertSame(10, SmsMessage::query()->where('auto_verified', true)->distinct()->count('matched_payment_id'));
        $this->assertSame(10, Payment::query()->where('status', PaymentStatus::Paid->value)->count());
    }

    public function test_the_same_sms_again_never_pays_a_second_order(): void
    {
        $key = $this->deviceKey();
        $other = $this->deviceKey('second phone');

        // The same customer has two open Rs 1,000 orders.
        $first = $this->order('O1', '1000.00', '03001234567');
        $second = $this->order('O2', '1000.00', '03001234567');
        $body = 'Rs 1,000.00 received from 03001234567 Ali. TID 778899.';

        $this->sms($key, $body, 'msg-1')->assertJsonPath('auto_verified', true);

        // The app retries the same message, a second phone forwards the same
        // text, and the bank re-sends it with different wording but the same TID.
        $this->sms($key, $body, 'msg-1')->assertOk()->assertJsonPath('status', 'duplicate');
        $this->sms($other, $body)->assertJsonPath('auto_verified', false);
        $this->sms($key, 'Dear customer, Rs 1,000.00 received from 03001234567. TID 778899')->assertJsonPath('auto_verified', false);

        // One transfer paid exactly one order (the latest), the other stays open.
        $this->assertSame(PaymentStatus::Paid, $second->fresh()->status);
        $this->assertSame(PaymentStatus::Pending, $first->fresh()->status);
    }

    public function test_numbers_sharing_the_visible_digits_are_left_for_manual_review(): void
    {
        $key = $this->deviceKey();

        // Two different customers whose numbers end in the same four digits.
        $ali = $this->order('ALI', '1000.00', '03001234567');
        $sana = $this->order('SANA', '1000.00', '03459994567');

        // The SMS only shows the last four digits, so it could be either.
        $this->sms($key, 'Rs 1,000.00 received from 03XX***4567. TID 5151.')
            ->assertJsonPath('auto_verified', false);

        $this->assertSame(PaymentStatus::Pending, $ali->fresh()->status);
        $this->assertSame(PaymentStatus::Pending, $sana->fresh()->status);
        Http::assertNothingSent();

        // The full number in the next SMS identifies the right customer.
        $this->sms($key, 'Rs 1,000.00 received from 03459994567 Sana. TID 5152.')
            ->assertJsonPath('auto_verified', true);
        $this->assertSame(PaymentStatus::Paid, $sana->fresh()->status);
        $this->assertSame(PaymentStatus::Pending, $ali->fresh()->status);
    }

    public function test_an_outgoing_transfer_that_mentions_credit_is_not_money_received(): void
    {
        $this->assertSame('debit', SmsMessage::direction('You have sent Rs 1,000.00 to 03001234567. It will be credited to the receiver shortly. TID 1.'));
        $this->assertSame('debit', SmsMessage::direction('Rs 500 transferred to 03001234567; receiver will see it as received.'));
        $this->assertSame('credit', SmsMessage::direction('Your account has been credited with Rs 500 sent by 03001234567.'));
        $this->assertSame('credit', SmsMessage::direction('Rs 1,500.00 received from 0300-1234567. TID 9.'));

        $key = $this->deviceKey();
        $payment = $this->order('X', '1000.00', '03001234567');

        // The merchant's own outgoing transfer of the same amount must not pay the order.
        $this->sms($key, 'You have sent Rs 1,000.00 to 03001234567. It will be credited to the receiver shortly. TID 1.')
            ->assertJsonPath('auto_verified', false);
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
    }
}
